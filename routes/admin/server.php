<?php 

use App\Http\Controllers\Admin\Server\{ServerController, ServerHistoryController, SubscriptionController};

Route::middleware(['auth:sanctum', 'adminOnly'])->prefix('admin')->group( function () {
	Route::controller(ServerController::class)->prefix('servers')->group( function () {
		Route::get('/', 'index');
		Route::get('/{server}', 'show');
		Route::delete('/{server}', 'destroy');
	});

	Route::controller(ServerHistoryController::class)->prefix('servers/{server}')->group( function () {
		Route::get('/billing', 'billing');
		Route::get('/upgrades', 'upgrades');
		Route::get('/tickets', 'tickets');
	});

	Route::controller(SubscriptionController::class)->prefix('users/{user}/servers/{server}')->group( function () {
		Route::patch('/subscriptions/{subscription}', 'update');
	});
});