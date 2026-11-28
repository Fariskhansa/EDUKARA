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
            guests: fn (Request $request) => $request->is('guru*') || $request->is('dashboard-guru*') ? '/login-guru' : '/login-siswa',
            users: fn (Request $request) => $request->user()?->teacher ? '/dashboard-guru' : '/dashboard-siswa'
        );
        $middleware->alias([
            'student.auth' => \App\Http\Middleware\EnsureUserIsStudent::class,
            'teacher.auth' => \App\Http\Middleware\EnsureUserIsTeacher::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
