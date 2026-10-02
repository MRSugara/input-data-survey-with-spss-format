<?php

namespace App\Http\Middleware;

use App\Models\Survey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi halaman survei menurut peran pengguna di survei itu.
 * Dipakai sebagai "survey:<kemampuan>" pada rute.
 */
class EnsureSurveyAccess
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $survey = $request->route('survey');

        // Bukan pemilik maupun anggota: diperlakukan seolah surveinya tidak ada.
        abort_unless($survey instanceof Survey && $survey->roleFor($request->user()) !== null, 404);
        abort_unless($survey->allows($request->user(), $ability), 403);

        return $next($request);
    }
}
