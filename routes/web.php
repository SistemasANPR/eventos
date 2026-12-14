<?php

declare(strict_types=1);

use App\Http\Controllers\Internal\ShowComponentCatalogController;
use App\Http\Controllers\Panel\PersonDataExportDownloadController;
use App\Http\Controllers\Panel\ShowEventLogoEditorController;
use App\Http\Controllers\Panel\ShowLandingEditorImageController;
use App\Http\Controllers\Panel\SubmissionExportDownloadController;
use App\Http\Controllers\Panel\SubmissionFileDownloadController;
use App\Http\Controllers\Panel\SubmissionFilePreviewController;
use App\Http\Controllers\Public\RedirectDirectoryAliasController;
use App\Http\Controllers\Public\ShowActivityMediaController;
use App\Http\Controllers\Public\ShowCallController;
use App\Http\Controllers\Public\ShowEventActivityController;
use App\Http\Controllers\Public\ShowEventController;
use App\Http\Controllers\Public\ShowEventDirectoryController;
use App\Http\Controllers\Public\ShowEventLogoController;
use App\Http\Controllers\Public\ShowEventProgramController;
use App\Http\Controllers\Public\ShowEventSpeakerController;
use App\Http\Controllers\Public\ShowEventSpeakersController;
use App\Http\Controllers\Public\ShowLandingImageController;
use App\Http\Controllers\Public\ShowLodgingImageController;
use App\Http\Controllers\Public\ShowPrivacyNoticeController;
use App\Http\Controllers\Public\ShowSpeakerPhotoController;
use App\Http\Controllers\Public\ShowSponsorLogoController;
use App\Http\Controllers\Public\ShowSubmissionConfirmationController;
use App\Http\Controllers\Public\ShowSubmissionFormController;
use App\Http\Controllers\Public\StoreSubmissionController;
use App\Http\Controllers\Public\SubmissionFileUploadController;
use App\Http\Middleware\EnsureEventIsAvailable;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventCaching;
use App\Http\Middleware\SetOrganizationFromRoute;
use Illuminate\Support\Facades\Route;

// La raíz no tiene página propia: lleva al inicio de sesión, que es la puerta de entrada de la plataforma.
Route::redirect('/', '/admin/login');

// El inicio de sesión de `/admin/login` es el único acceso, de organizadores y de plataforma (CA-001-34, plan 017).
// La ruta con nombre `login` existe porque el framework redirige a ella a los invitados;
// `/register` no existe y responde 404.
Route::redirect('/login', '/admin/login')->name('login');

// Catálogo interno de componentes (design.md §1.4): sin organización, sin enlace en menús y con
// acceso restringido por entorno o por plataforma (404 si no se cumple). Ver el controlador.
Route::middleware(HandleInertiaRequests::class)
    ->get('components', ShowComponentCatalogController::class)
    ->name('components.index');

// Sitio público (ADR-0004, Inertia sin SSR). Un solo esquema de URL: `/{organization:slug}/...`
// (plan 001 D1). `SetOrganizationFromRoute` fija la organización antes del binding y
// `scopeBindings` acota el evento a ella: el de otra organización responde 404.
Route::middleware([SetOrganizationFromRoute::class, HandleInertiaRequests::class])
    ->prefix('{organization:slug}')
    ->scopeBindings()
    ->group(function (): void {
        // Las páginas y el envío pasan por `EnsureEventIsAvailable` (plan 032): evento archivado → 410 «no disponible»,
        // en borrador → 404. Las rutas de medios y la subida de archivos no lo usan y siguen en 404 (CA-032-13).
        Route::get('events/{event:slug}', ShowEventController::class)
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.show');
        // Logotipo del evento (plan 027, CA-027-10 y 11): el disco `media` es privado; solo con el evento publicado.
        Route::get('events/{event:slug}/logo', ShowEventLogoController::class)->name('public.events.logo');
        Route::get('events/{event:slug}/privacy', ShowPrivacyNoticeController::class)
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.privacy');
        // Programa público del evento (plan 029, E-19): solo lectura, sin sesión; un día por vista.
        Route::get('events/{event:slug}/program', ShowEventProgramController::class)
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.program');
        // Ponentes y detalle de actividad: el identificador es el uuid; si no lo es, 404 sin consultar.
        Route::get('events/{event:slug}/speakers', ShowEventSpeakersController::class)
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.speakers.index');
        Route::get('events/{event:slug}/speakers/{speaker}', ShowEventSpeakerController::class)
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.speakers.show');
        Route::get('events/{event:slug}/activities/{activity}', ShowEventActivityController::class)
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.activities.show');
        // Páginas públicas de patrocinadores y de hospedajes (plan 041): la landing del evento arriba y el directorio de registrados
        // abajo. Rutas en inglés (ADR-0006); las ligas en español redirigen a ellas. La página sin publicar responde 404 desde el controlador.
        Route::get('events/{event:slug}/sponsors', ShowEventDirectoryController::class)
            ->defaults('directory', 'sponsors')
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.sponsors.index');
        Route::get('events/{event:slug}/lodgings', ShowEventDirectoryController::class)
            ->defaults('directory', 'lodgings')
            ->middleware(EnsureEventIsAvailable::class)
            ->name('events.lodgings.index');
        Route::get('events/{event:slug}/patrocinadores', RedirectDirectoryAliasController::class)->defaults('directory', 'sponsors')->middleware(EnsureEventIsAvailable::class)->name('events.sponsors.alias');
        Route::get('events/{event:slug}/hospedajes', RedirectDirectoryAliasController::class)->defaults('directory', 'lodgings')->middleware(EnsureEventIsAvailable::class)->name('events.lodgings.alias');
        Route::get('events/{event:slug}/call/{call:slug}', ShowCallController::class)
            ->middleware(EnsureEventIsAvailable::class)
            ->name('calls.show');
        // Imágenes del programa (plan 021, CA-021-18): el disco `media` es privado y solo se sirven las
        // de registros publicados y no borrados, de un evento publicado.
        Route::get('events/{event:slug}/speakers/{speaker}/photo', ShowSpeakerPhotoController::class)->name('public.speakers.photo');
        // Logotipo de un patrocinador (plan 033, DA-13): solo de un evento publicado; el disco `media` sigue siendo privado.
        Route::get('events/{event:slug}/sponsors/{sponsor}/logo', ShowSponsorLogoController::class)->name('public.sponsors.logo');
        // Logotipo e imágenes de un hospedaje (plan 041): solo de un evento publicado; el disco `media` sigue siendo privado.
        Route::get('events/{event:slug}/lodgings/{lodging}/logo', [ShowLodgingImageController::class, 'logo'])->name('public.lodgings.logo');
        Route::get('events/{event:slug}/lodgings/{lodging}/images/{image}', [ShowLodgingImageController::class, 'image'])->name('public.lodgings.image');
        Route::get('events/{event:slug}/activities/{activity}/{type}', ShowActivityMediaController::class)
            ->whereIn('type', ['icon', 'image'])
            ->name('public.activities.media');
        // Imágenes de la landing (plan 022, CA-022-32): solo las de la versión publicada, de un evento publicado.
        Route::get('events/{event:slug}/landing/images/{image}', ShowLandingImageController::class)->name('public.landings.image');
        // Subida pública de archivos de propuesta (plan 007): responde JSON y se acota con token y cuotas.
        Route::post('events/{event:slug}/call/{call}/files', SubmissionFileUploadController::class)
            ->middleware('throttle:60,1')
            ->name('calls.files.store');
        // Formulario público de envío (plan 006, H-006-7). Sin caché: lleva claves emitidas a la sesión.
        Route::middleware(PreventCaching::class)->group(function (): void {
            Route::get('events/{event:slug}/call/{call:slug}/submit', ShowSubmissionFormController::class)
                ->middleware(EnsureEventIsAvailable::class)
                ->name('calls.submit.show');
            Route::post('events/{event:slug}/call/{call:slug}/submit', StoreSubmissionController::class)
                ->middleware([EnsureEventIsAvailable::class, 'throttle:60,1'])
                ->name('calls.submit.store');
            Route::get('events/{event:slug}/call/{call:slug}/submitted', ShowSubmissionConfirmationController::class)
                ->middleware(EnsureEventIsAvailable::class)
                ->name('calls.submitted');
        });
    });

// Descarga de archivos de propuesta por organizadores (plan 007, H-007-2). Bajo el prefijo `admin/`
// del panel de Filament, pero como ruta web propia: autenticada con `auth` y con la organización
// fijada por la ruta. Decisión: `tenantRoutes()` de Filament exigiría tocar el proveedor del panel.
Route::middleware(['auth', SetOrganizationFromRoute::class])
    ->get('admin/{organization:slug}/submission-files/{file}', SubmissionFileDownloadController::class)
    ->name('submission-files.download');

// Descarga del evaluador (plan 011, H-011-3): el mismo controlador y la misma Action; la Policy de
// `SubmissionFilePolicy` deja pasar a quien tiene la propuesta asignada, con nombre neutro en pantalla.
Route::middleware(['auth', SetOrganizationFromRoute::class])
    ->get('reviewer/{organization:slug}/submission-files/{file}', SubmissionFileDownloadController::class)
    ->name('reviewer-submission-files.download');

// Vista previa de la imagen de una propuesta dentro del detalle del evaluador (plan 042, DA-14): el mismo
// controlador y la misma Action que la del organizador; la Policy deja pasar solo a quien tiene la propuesta
// asignada y, con revisión ciega, no entrega lo que delata al autor.
Route::middleware(['auth', SetOrganizationFromRoute::class])
    ->get('reviewer/{organization:slug}/submission-files/{file}/preview', SubmissionFilePreviewController::class)
    ->name('reviewer-submission-files.preview');

// Vista previa de la imagen de una propuesta dentro del detalle del panel (misma autorización que la descarga).
Route::middleware(['auth', SetOrganizationFromRoute::class])
    ->get('admin/{organization:slug}/submission-files/{file}/preview', SubmissionFilePreviewController::class)
    ->name('submission-files.preview');

// Imágenes de la landing para el editor del panel (plan 022, DA-7): también las del borrador. Misma forma que
// la descarga de archivos de propuesta; `events.manage` lo decide la Policy dentro del controlador.
Route::middleware(['auth', SetOrganizationFromRoute::class])
    ->get('admin/{organization:slug}/events/{event}/landing/images/{image}', ShowLandingEditorImageController::class)
    ->name('landing-editor.images.show');

// Logotipo del evento para el formulario del panel (plan 027, DA-4): también con el evento en borrador.
// `events.manage` lo decide la Policy dentro del controlador.
Route::middleware(['auth', SetOrganizationFromRoute::class])
    ->get('admin/{organization:slug}/events/{event}/logo', ShowEventLogoEditorController::class)
    ->name('event-logo.show');

// Descarga del archivo de una exportación de propuestas (plan 009, H-009-3, CA-009-19). Misma forma que
// la descarga de archivos de propuesta: `auth`, organización fijada por la ruta y, además, URL firmada
// de 5 minutos (`signed`) que lleva el identificador de quien la pidió.
Route::middleware(['auth', 'signed', SetOrganizationFromRoute::class])
    ->get('admin/{organization:slug}/submission-exports/{export}', SubmissionExportDownloadController::class)
    ->name('submission-exports.download');

// Descarga del archivo de una exportación de datos de una persona (plan 014, H-014-4, CA-014-20). Igual que la
// de propuestas: `auth`, URL firmada de 10 minutos con el identificador de quien la pidió y organización de la ruta.
Route::middleware(['auth', 'signed', SetOrganizationFromRoute::class])
    ->get('admin/{organization:slug}/person-data-exports/{export}', PersonDataExportDownloadController::class)
    ->name('person-data-exports.download');

// Rutas del autor de una propuesta (plan 006).
require __DIR__.'/author.php';
