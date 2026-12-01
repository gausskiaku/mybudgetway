<?php

use App\Modules\Admin\Http\Middleware\EnsurePlatformAdmin;
use App\Modules\Platform\Http\Middleware\EnsureEmailIsVerifiedIfRequired;
use App\Modules\Platform\Http\Middleware\MaintenanceMode;
use App\Modules\Platform\Http\Middleware\RegistrationGate;
use App\Modules\Platform\Http\Middleware\RequireFeature;
use App\Modules\Platform\Services\ErrorReporter;
use App\Modules\Shared\Http\Middleware\EnsureNotSuspended;
use App\Modules\Shared\Http\Middleware\PreventDuplicateSubmissions;
use App\Modules\Shared\Http\Middleware\ResetCurrentWorkspace;
use App\Modules\Shared\Http\Middleware\SecurityHeaders;
use App\Modules\Shared\Http\Middleware\SetLocale;
use App\Modules\Shared\Http\Middleware\ThrottleSensitiveEndpoints;
use App\Modules\Shared\Http\Middleware\TrackActivity;
use App\Modules\Shared\Tenancy\WorkspaceMismatchException;
use App\Modules\Workspaces\Http\Middleware\EnsureWorkspaceMember;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(prepend: [
            ResetCurrentWorkspace::class,
        ], append: [
            SetLocale::class,
            EnsureNotSuspended::class,
            ThrottleSensitiveEndpoints::class,
            PreventDuplicateSubmissions::class,
            RegistrationGate::class,
            MaintenanceMode::class,
            TrackActivity::class,
            SecurityHeaders::class,
        ]);

        // Read by a script to send the browser's time zone; not sensitive.
        $middleware->encryptCookies(except: ['tz']);

        $middleware->alias([
            'workspace.member' => EnsureWorkspaceMember::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'feature' => RequireFeature::class,
            'verified' => EnsureEmailIsVerifiedIfRequired::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));

        // Unverified users are stopped before any route-model lookup happens.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureEmailIsVerifiedIfRequired::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Never flash secrets or financial inputs back into the session on errors.
        $exceptions->dontFlash([
            'current_password', 'password', 'password_confirmation',
        ]);

        // Failed pages are grouped in the admin and emailed (see ErrorReporter).
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            app(ErrorReporter::class)->handle($response, $e, $request);

            return $response;
        });

        // A cross-workspace write is treated as "not found" for the client.
        $exceptions->render(function (WorkspaceMismatchException $e) {
            abort(404);
        });
    })->create();
