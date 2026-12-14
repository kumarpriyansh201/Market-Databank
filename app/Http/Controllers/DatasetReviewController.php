<?php

namespace App\Http\Controllers;

use App\Models\DatasetReview;
use App\Models\MarketData;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class DatasetReviewController extends Controller
{
    public function store(Request $request, MarketData $marketData)
    {
        $this->authorize('view', $marketData);

        if ($marketData->status !== 'approved') {
            return back()->with('error', 'Only approved datasets can be rated or reviewed.');
        }

        $user = $request->user();
        if (DatasetReview::where('market_data_id', $marketData->id)->where('user_id', $user->id)->exists()) {
            return back()->withErrors(['rating' => 'You have already reviewed this dataset. You can edit or delete your existing review.']);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        $review = DatasetReview::create([
            'market_data_id' => $marketData->id,
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'review' => $validated['review'] ?? null,
            'is_approved' => true,
        ]);

        AuditLogger::log(
            'review.created',
            "Review ({$review->rating}/5) posted on dataset #{$marketData->id}.",
            'DatasetReview',
            $review->id,
            ['market_data_id' => $marketData->id, 'rating' => $review->rating],
            $user,
            $request
        );

        return back()->with('success', 'Thank you for rating this dataset!');
    }

    public function update(Request $request, DatasetReview $review)
    {
        $this->authorize('update', $review);

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        $review->update([
            'rating' => $validated['rating'],
            'review' => $validated['review'] ?? null,
        ]);

        return back()->with('success', 'Your review has been updated.');
    }

    public function destroy(Request $request, DatasetReview $review)
    {
        $this->authorize('delete', $review);

        $id = $review->id;
        $datasetId = $review->market_data_id;
        $review->delete();

        AuditLogger::log(
            'review.deleted',
            "Review #{$id} on dataset #{$datasetId} was deleted.",
            'DatasetReview',
            $id,
            ['market_data_id' => $datasetId],
            $request->user(),
            $request
        );

        return back()->with('success', 'Review deleted.');
    }

    public function moderate(Request $request, DatasetReview $review)
    {
        $this->authorize('moderate', $review);

        $validated = $request->validate([
            'is_approved' => 'required|boolean',
        ]);

        $review->update([
            'is_approved' => (bool) $validated['is_approved'],
            'moderated_by' => $request->user()->id,
            'moderated_at' => now(),
        ]);

        $state = $review->is_approved ? 'approved' : 'hidden';

        AuditLogger::log(
            'review.moderated',
            "Review #{$review->id} marked as {$state} by admin.",
            'DatasetReview',
            $review->id,
            ['is_approved' => $review->is_approved, 'market_data_id' => $review->market_data_id],
            $request->user(),
            $request
        );

        return back()->with('success', "Review {$state}.");
    }
}
