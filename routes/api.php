<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StudyController;
use App\Http\Controllers\Api\QuizController;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::prefix('studies')->group(function () {
        Route::post('/',           [StudyController::class, 'store']);
        Route::get('/',            [StudyController::class, 'index']);
        Route::get('/{id}',        [StudyController::class, 'show']);
        Route::get('/{id}/status', [StudyController::class, 'status']);

        // Quiz
        Route::post('/{studyId}/quiz/start',                    [QuizController::class, 'start']);
        Route::post('/{studyId}/quiz/{attemptId}/submit',       [QuizController::class, 'submit']);
        Route::get('/{studyId}/quiz/{attemptId}/result',        [QuizController::class, 'result']);
        Route::get('/{studyId}/attempts',                       [QuizController::class, 'attempts']);
    });
});
