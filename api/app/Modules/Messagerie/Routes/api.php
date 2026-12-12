<?php

use App\Modules\Messagerie\Http\Controllers\MessagerieController;
use Illuminate\Support\Facades\Route;

// Messagerie interne : tout compte actif, sans permission particulière ; seuls les participants
// voient une conversation.
Route::middleware(['auth:sanctum', 'compte.actif'])->group(function () {
    Route::get('conversations', [MessagerieController::class, 'index'])->name('conversations.index');
    Route::post('conversations', [MessagerieController::class, 'store'])->middleware('throttle:30,1')->name('conversations.store');
    Route::get('conversations/{uuid}', [MessagerieController::class, 'show'])->whereUuid('uuid')->name('conversations.show');
    Route::post('conversations/{uuid}/messages', [MessagerieController::class, 'repondre'])->whereUuid('uuid')
        ->middleware('throttle:60,1')->name('conversations.repondre');
    Route::put('conversations/{uuid}/archive', [MessagerieController::class, 'archiver'])->whereUuid('uuid')->name('conversations.archiver');
    Route::get('non-lues', [MessagerieController::class, 'nonLues'])->name('non-lues');
    Route::get('destinataires', [MessagerieController::class, 'destinataires'])->name('destinataires');
    Route::get('pieces-jointes/{uuid}/lien', [MessagerieController::class, 'lienPieceJointe'])->whereUuid('uuid')->name('pieces-jointes.lien');
});
