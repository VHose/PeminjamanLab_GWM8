<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureVisitorApproved;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => EnsureRole::class,
            'visitor.approved' => EnsureVisitorApproved::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Illuminate\Routing\Exceptions\InvalidSignatureException $e, \Illuminate\Http\Request $request) {
            if ($request->is('email/verify/*')) {
                $currentUser = \Illuminate\Support\Facades\Auth::user();
                if ($currentUser && $currentUser->isExpiredUnverifiedVisitor()) {
                    \Illuminate\Support\Facades\Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                \App\Models\User::purgeExpiredUnverifiedVisitors();

                return redirect()->route('register')->with(
                    'error',
                    'Tautan verifikasi email tidak valid atau telah melewati batas waktu 24 jam. Pendaftaran dibatalkan otomatis, silakan daftar kembali.'
                );
            }
        });
    })->create();
