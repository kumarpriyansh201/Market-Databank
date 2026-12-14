<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    // ── Users ──
    public function users(Request $request)
    {
        $query = User::query();
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }
        if ($request->filled('role')) {
            if ($request->role === 'user') {
                $query->whereIn('role', ['user', 'viewer']);
            } else {
                $query->where('role', $request->role);
            }
        }
        $users = $query->latest()->paginate(15)->withQueryString();

        return view('admin.users', compact('users'));
    }

    public function editUser(User $user)
    {
        return view('admin.edit-user', compact('user'));
    }

    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'role' => 'required|in:admin,contributor,user',
            'is_active' => 'boolean',
        ]);

        // Persist user as viewer for compatibility with the existing users role enum.
        $validated['role'] = match ($validated['role']) {
            'admin' => 'admin',
            'contributor' => 'contributor',
            default => 'viewer',
        };
        $validated['is_active'] = $request->has('is_active');

        if ($user->id === auth()->id() && ($validated['role'] !== 'admin' || !$validated['is_active'])) {
            return back()
                ->withInput()
                ->with('error', 'You cannot remove your own admin role or deactivate your own account.');
        }

        $oldRole = $user->role;
        $oldActive = (bool) $user->is_active;

        $user->update($validated);

        if ($oldRole !== $user->role) {
            AuditLogger::log(
                'user.role_updated',
                "Changed role for user '{$user->name}' (#{$user->id}) from '{$oldRole}' to '{$user->role}'.",
                'User',
                $user->id,
                ['old_role' => $oldRole, 'new_role' => $user->role]
            );
        }

        if ($oldActive !== (bool) $user->is_active) {
            $action = $user->is_active ? 'user.activated' : 'user.deactivated';
            $verb = $user->is_active ? 'Activated' : 'Deactivated';
            AuditLogger::log(
                $action,
                "{$verb} user account '{$user->name}' (#{$user->id}).",
                'User',
                $user->id,
                ['is_active' => (bool) $user->is_active]
            );
        }

        return redirect()->route('admin.users')->with('success', 'User updated successfully!');
    }

    public function deleteUser(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $id = $user->id;
        $name = $user->name;
        $role = $user->role;
        $user->delete();

        AuditLogger::log(
            'user.deleted',
            "Deleted user '{$name}' (#{$id}, role: {$role}).",
            'User',
            $id,
            ['deleted_role' => $role]
        );

        return redirect()->route('admin.users')->with('success', 'User deleted successfully!');
    }

    // ── Approvals ──
    public function approvals(Request $request)
    {
        $query = MarketData::with(['product', 'location', 'user', 'category'])
            ->where('status', '!=', 'draft');

        $status = $request->get('status', 'pending');
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $marketData = $query->latest()->paginate(15)->withQueryString();

        return view('admin.approvals', compact('marketData', 'status'));
    }

    public function approve(MarketData $marketData)
    {
        $marketData->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        $productName = $marketData->product?->name ?? 'Market Dataset #' . $marketData->id;
        $submitterName = $marketData->user?->name ?? 'Contributor';

        if ($marketData->user_id) {
            UserNotification::create([
                'user_id' => $marketData->user_id,
                'title' => 'Data Approved',
                'message' => "Your market data for {$productName} has been approved.",
                'type' => 'success',
                'link' => route('market-data.show', $marketData),
            ]);
        }

        $now = now();
        $viewerIds = User::where('role', 'viewer')->where('is_active', true)->pluck('id');
        if ($viewerIds->isNotEmpty()) {
            $notifications = $viewerIds->map(fn ($viewerId) => [
                'user_id' => $viewerId,
                'title' => 'New Dataset Available',
                'message' => "New dataset '{$productName}' has been uploaded by {$submitterName}.",
                'type' => 'info',
                'link' => route('market-data.show', $marketData),
                'is_read' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            UserNotification::insert($notifications);
        }

        AuditLogger::log(
            'dataset.approved',
            "Approved dataset '{$marketData->display_title}' (#{$marketData->id}).",
            'MarketData',
            $marketData->id,
            ['owner_id' => $marketData->user_id, 'product_id' => $marketData->product_id]
        );

        return back()->with('success', 'Market data approved!');
    }

    public function reject(Request $request, MarketData $marketData)
    {
        $request->validate(['rejection_reason' => 'required|string|max:500']);

        $marketData->update([
            'status' => 'rejected',
            'rejection_reason' => $request->rejection_reason,
        ]);

        $productName = $marketData->product?->name ?? 'Market Dataset #' . $marketData->id;

        if ($marketData->user_id) {
            UserNotification::create([
                'user_id' => $marketData->user_id,
                'title' => 'Data Rejected',
                'message' => "Your market data for {$productName} was rejected: {$request->rejection_reason}",
                'type' => 'error',
                'link' => route('market-data.show', $marketData),
            ]);
        }

        AuditLogger::log(
            'dataset.rejected',
            "Rejected dataset '{$marketData->display_title}' (#{$marketData->id}).",
            'MarketData',
            $marketData->id,
            ['reason' => $request->rejection_reason, 'owner_id' => $marketData->user_id]
        );

        return back()->with('success', 'Market data rejected.');
    }

    // ── Categories ──
    public function categories()
    {
        $categories = Category::withCount('products')->get();

        return view('admin.categories', compact('categories'));
    }

    public function storeCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'icon' => 'nullable|string|max:100',
        ]);

        $category = Category::create($validated);

        AuditLogger::log(
            'category.created',
            "Created category '{$category->name}' (#{$category->id}).",
            'Category',
            $category->id
        );

        return back()->with('success', 'Category created!');
    }

    public function updateCategory(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'icon' => 'nullable|string|max:100',
            'is_active' => 'boolean',
        ]);
        $validated['is_active'] = $request->has('is_active');
        $category->update($validated);

        AuditLogger::log(
            'category.updated',
            "Updated category '{$category->name}' (#{$category->id}).",
            'Category',
            $category->id,
            ['is_active' => (bool) $category->is_active]
        );

        return back()->with('success', 'Category updated!');
    }

    public function deleteCategory(Category $category)
    {
        if ($category->marketData()->exists() || $category->products()->exists()) {
            return back()->with('error', 'Cannot delete category while linked products or market datasets exist. Deactivate it instead.');
        }

        $id = $category->id;
        $name = $category->name;
        $category->delete();

        AuditLogger::log(
            'category.deleted',
            "Deleted category '{$name}' (#{$id}).",
            'Category',
            $id
        );

        return back()->with('success', 'Category deleted!');
    }

    // ── Products ──
    public function products(Request $request)
    {
        $query = Product::with('category');
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        $products = $query->latest()->paginate(15)->withQueryString();
        $categories = Category::where('is_active', true)->get();

        return view('admin.products', compact('products', 'categories'));
    }

    public function storeProduct(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'unit' => 'required|string|max:50',
            'description' => 'nullable|string|max:500',
        ]);

        $product = Product::create($validated);

        AuditLogger::log(
            'product.created',
            "Created product '{$product->name}' (#{$product->id}).",
            'Product',
            $product->id,
            ['category_id' => $product->category_id, 'unit' => $product->unit]
        );

        return back()->with('success', 'Product created!');
    }

    public function updateProduct(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'unit' => 'required|string|max:50',
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ]);
        $validated['is_active'] = $request->has('is_active');
        $product->update($validated);

        AuditLogger::log(
            'product.updated',
            "Updated product '{$product->name}' (#{$product->id}).",
            'Product',
            $product->id,
            ['is_active' => (bool) $product->is_active]
        );

        return back()->with('success', 'Product updated!');
    }

    public function deleteProduct(Product $product)
    {
        if ($product->marketData()->exists()) {
            return back()->with('error', 'Cannot delete product while linked market datasets exist. Mark it inactive instead.');
        }

        $id = $product->id;
        $name = $product->name;
        $product->delete();

        AuditLogger::log(
            'product.deleted',
            "Deleted product '{$name}' (#{$id}).",
            'Product',
            $id
        );

        return back()->with('success', 'Product deleted!');
    }

    // ── Locations ──
    public function locations()
    {
        $locations = Location::withCount('marketData')->get();

        return view('admin.locations', compact('locations'));
    }

    public function storeLocation(Request $request)
    {
        $request->merge(['slug' => Str::slug((string) $request->input('name'))]);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'state' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'slug' => ['required', 'string', 'max:255', Rule::unique('locations', 'slug')],
        ]);

        $location = Location::create($validated);

        AuditLogger::log(
            'location.created',
            "Created location '{$location->name}' (#{$location->id}).",
            'Location',
            $location->id
        );

        return back()->with('success', 'Location created!');
    }

    public function updateLocation(Request $request, Location $location)
    {
        $request->merge(['slug' => Str::slug((string) $request->input('name'))]);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'state' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'slug' => ['required', 'string', 'max:255', Rule::unique('locations', 'slug')->ignore($location->id)],
        ]);

        $location->update($validated);

        AuditLogger::log(
            'location.updated',
            "Updated location '{$location->name}' (#{$location->id}).",
            'Location',
            $location->id
        );

        return back()->with('success', 'Location updated!');
    }

    public function deleteLocation(Location $location)
    {
        if ($location->marketData()->exists()) {
            return back()->with('error', 'Cannot delete location while linked market datasets exist.');
        }

        $id = $location->id;
        $name = $location->name;
        $location->delete();

        AuditLogger::log(
            'location.deleted',
            "Deleted location '{$name}' (#{$id}).",
            'Location',
            $id
        );

        return back()->with('success', 'Location deleted!');
    }

    // ── Audit Logs ──
    public function auditLogs(Request $request)
    {
        $query = AuditLog::query()->with('user');

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('resource_type')) {
            $query->where('resource_type', $request->resource_type);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('actor_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%");
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $logs = $query->latest()->paginate(20)->withQueryString();
        $actions = AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action');
        $resourceTypes = AuditLog::query()->select('resource_type')->whereNotNull('resource_type')->distinct()->orderBy('resource_type')->pluck('resource_type');

        return view('admin.audit-logs', compact('logs', 'actions', 'resourceTypes'));
    }
}
