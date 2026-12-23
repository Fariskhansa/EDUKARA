<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectTo(
            guests: fn (Request $request) => $request->is('guru*') || $request->is('dashboard-guru*') || $request->is('pelanggaran*') || $request->is('admin*') || $request->is('logout-guru*') ? '/login-guru' : '/login-siswa',
            users: fn (Request $request) => $request->user()?->hasRole('admin_sistem')
                ? '/admin'
                : ($request->user()?->teacher
                    ? '/dashboard-guru'
                    : ($request->user()?->hasPermission('violation.view')
                        ? '/pelanggaran/dashboard'
                        : ($request->user()?->student?->managedClass() ? '/dashboard-pj-siswa' : '/dashboard-siswa')))
        );
        $middleware->alias([
            'student.auth' => \App\Http\Middleware\EnsureUserIsStudent::class,
            'teacher.auth' => \App\Http\Middleware\EnsureUserIsTeacher::class,
            'violation.access' => \App\Http\Middleware\EnsureViolationAccess::class,
            'parent.auth' => \App\Http\Middleware\EnsureParentAuthenticated::class,
            'admin.auth' => \App\Http\Middleware\EnsureUserIsAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
