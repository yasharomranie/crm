<?php

namespace App\Http\Middleware;

use App\Domain\License\PackageGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes a public or API route when the installation's software package does
 * not include the module it belongs to («package:guide-settings»). The tier
 * of each module is the one the developer set on the «بسته و مجوز» page.
 * A signed-in developer always passes. The web answers 404 (the page simply
 * does not exist for this package); the API answers 403 with a message.
 */
class EnsurePackageIncludes
{
    public function __construct(private PackageGate $packageGate) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        if ($this->packageGate->allowsModule($module) || Auth::guard('web')->user()?->isDeveloper()) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            abort(403, 'این امکان در بستهٔ نرم‌افزار شما نیست.');
        }

        abort(404);
    }
}
