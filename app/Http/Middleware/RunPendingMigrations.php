<?php

namespace App\Http\Middleware;

use App\Support\AutoMigrate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** First request after a deploy with new migrations brings the database up to date (see AutoMigrate). */
class RunPendingMigrations
{
    public function handle(Request $request, Closure $next): Response
    {
        AutoMigrate::runIfNeeded();

        return $next($request);
    }
}
