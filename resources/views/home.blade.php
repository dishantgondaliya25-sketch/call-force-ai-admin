@extends('layouts.app')

@section('page-title', 'Dashboard')

@section('content')
    <div class="page-title">Dashboard</div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div style="width:46px;height:46px;background:#eff6ff;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="bi bi-people-fill" style="font-size:1.2rem;color:#3b82f6;"></i>
                    </div>
                    <div>
                        <div style="font-size:.75rem;color:#94a3b8;font-weight:500;text-transform:uppercase;letter-spacing:.6px;">Total Users</div>
                        <div style="font-size:1.5rem;font-weight:700;color:#1e293b;line-height:1.2;">0</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div style="width:46px;height:46px;background:#f0fdf4;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="bi bi-check2-circle" style="font-size:1.2rem;color:#22c55e;"></i>
                    </div>
                    <div>
                        <div style="font-size:.75rem;color:#94a3b8;font-weight:500;text-transform:uppercase;letter-spacing:.6px;">Active</div>
                        <div style="font-size:1.5rem;font-weight:700;color:#1e293b;line-height:1.2;">0</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Welcome</div>
        <div class="card-body">
            @if (session('status'))
                <div class="alert alert-success" role="alert">{{ session('status') }}</div>
            @endif
            {{ __('You are logged in!') }}
        </div>
    </div>
@endsection
