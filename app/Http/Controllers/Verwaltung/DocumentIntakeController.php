<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Http\Middleware\CameraPermission;
use App\Transition\Scan\ScanPdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zuteilung › Dokumenteneingang (#707, U93, Auflagen 1940–1949): «Papier zuordnen» (PaperCodeController) und «Scan
 * einlesen» (PaperScanController) als Register derselben Seite, damit ein geladener Stapel beim Wechsel erhalten bleibt.
 */
class DocumentIntakeController extends Controller
{
    public function __invoke(Request $request, PaperCodeController $paper, PaperScanController $scan): Response
    {
        // nur über den Knopf der Seite, nicht über einen Link oder ein Lesezeichen (Auflage 1944); ältere Browser melden nichts
        $camera = $request->boolean('kamera') && in_array($request->header('Sec-Fetch-Site'), [null, 'same-origin'], true);
        if ($camera) {
            CameraPermission::allow($request);
        }

        return Inertia::render('verwaltung/zuteilung/dokumenteneingang', [
            // je Register einzeln nachladbar, sonst zählte jede Papierprüfung als Zugriff auf den Stapel (Auflage 1354)
            'result' => fn () => $paper->result($request),
            'stack' => fn () => $scan->stack($request),
            'camera' => $camera,
            'limits' => ['pages' => PaperScanController::MAX_PAGES, 'file_mb' => 50, 'pages_per_document' => ScanPdf::MAX_PAGES],
        ]);
    }
}
