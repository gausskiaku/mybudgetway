<?php

use Illuminate\Support\Facades\Route;

it('shows a clean 404 page', function () {
    $this->get('/cette-page-nexiste-pas')->assertNotFound()
        ->assertSee('data-testid="error-404"', false)->assertSee(__('errors.pages.404.title'))->assertSee(__('errors.home'));
});

it('shows a clean 500 page without technical details', function () {
    config(['app.debug' => false]);
    Route::get('/_boom', fn () => throw new RuntimeException('secret detail'));

    $this->get('/_boom')->assertStatus(500)
        ->assertSee('data-testid="error-500"', false)->assertSee(__('errors.pages.500.title'))->assertDontSee('secret detail');
});

it('shows a clean page for 403, 419 and 503', function (int $code) {
    config(['app.debug' => false]);
    Route::get('/_code', fn () => abort($code));

    $this->get('/_code')->assertStatus($code)->assertSee('data-testid="error-'.$code.'"', false)->assertSee(__('errors.pages.'.$code.'.title'));
})->with([403, 419, 503]);
