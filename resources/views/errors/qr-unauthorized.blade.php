@extends('layouts.public')

@section('title', 'Access Restricted · Darul Ifta Kauzariyya')

@section('content')
<div class="container py-5 my-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <div class="card border-0 shadow-sm rounded-4 text-center p-4 p-md-5" style="border-top: 4px solid #dc3545 !important;">
                <div class="mb-4">
                    <span class="d-inline-flex align-items-center justify-content-center bg-danger-subtle text-danger rounded-circle" style="width: 80px; height: 80px;">
                        <i class="bi bi-shield-lock-fill" style="font-size: 2.5rem;"></i>
                    </span>
                </div>

                <span class="badge bg-danger-subtle text-danger align-self-center px-3 py-1.5 rounded-pill fw-semibold text-uppercase mb-2" style="font-size: 0.75rem; letter-spacing: 0.5px;">
                    403 · Authorization Required
                </span>

                <h3 class="fw-bold text-dark mb-2">Restricted Fatwa Workflow</h3>
                <p class="text-muted small mb-4">
                    You do not have the required scholarly or administrative role permissions to access the workflow for inquiry <strong>#{{ $referenceCode ?? 'N/A' }}</strong>.
                </p>

                <div class="bg-light p-3 rounded-3 text-start mb-4 border" style="font-size: 0.85rem;">
                    <div class="d-flex align-items-start gap-2 mb-2">
                        <i class="bi bi-info-circle-fill text-primary mt-0.5"></i>
                        <span>This QR code is reserved exclusively for the <strong>Assigned Mufti</strong>, <strong>Authorized Verifier</strong>, or <strong>System Administrators</strong>.</span>
                    </div>
                    <div class="d-flex align-items-start gap-2 text-muted">
                        <i class="bi bi-person-badge mt-0.5"></i>
                        <span>Current Account: <strong>{{ Auth::user()->name ?? 'Guest' }}</strong> ({{ Auth::user()->email ?? 'None' }})</span>
                    </div>
                </div>

                <div class="d-flex flex-column flex-sm-row gap-2 justify-content-center">
                    <a href="{{ route('home') }}" class="btn btn-outline-secondary px-4 rounded-pill">
                        <i class="bi bi-house me-1"></i> Home
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-danger px-4 rounded-pill w-100">
                            <i class="bi bi-box-arrow-right me-1"></i> Switch Account
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
