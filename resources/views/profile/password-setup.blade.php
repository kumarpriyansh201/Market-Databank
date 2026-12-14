@extends('layouts.app')
@section('title', 'Set Up Local Password - Market Databank')

@section('content')
<div class="page-header">
    <h1><i class="fas fa-key me-2"></i> Set Up Local Password</h1>
    <p>Create a password for direct email sign-in while preserving your Google OAuth login.</p>
</div>

<div class="row">
    <div class="col-md-7 col-lg-6">
        <div class="card-modern">
            <div class="card-body-modern">
                <form method="POST" action="{{ route('profile.password-setup.store') }}" class="form-modern">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <div class="mb-3">
                        <label class="form-label" for="setupPassword">New Password *</label>
                        <input id="setupPassword" type="password" name="password" class="form-control" minlength="8" required autocomplete="new-password">
                        @error('password') <small class="text-danger">{{ $message }}</small> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="setupPasswordConfirm">Confirm Password *</label>
                        <input id="setupPasswordConfirm" type="password" name="password_confirmation" class="form-control" minlength="8" required autocomplete="new-password">
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary-modern">
                            <i class="fas fa-check me-2"></i> Save Local Password
                        </button>
                        <a href="{{ route('profile') }}" class="btn btn-outline-modern">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
