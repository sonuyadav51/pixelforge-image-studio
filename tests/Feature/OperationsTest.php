<?php

use App\Http\Responses\NeutralPasswordResetLinkResponse;
use App\Models\User;

it('reports database, cache and storage on /health', function () {
    $this->getJson('/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'cache' => 'ok', 'storage' => 'ok']]);
});

it('answers the same for known and unknown emails on forgot password', function () {
    User::factory()->create(['email' => 'asksonuaa+known@gmail.com']);

    $known = $this->post('/forgot-password', ['email' => 'asksonuaa+known@gmail.com']);
    $unknown = $this->post('/forgot-password', ['email' => 'asksonuaa+nobody@gmail.com']);

    $known->assertSessionHas('status', NeutralPasswordResetLinkResponse::MESSAGE)->assertSessionHasNoErrors();
    $unknown->assertSessionHas('status', NeutralPasswordResetLinkResponse::MESSAGE)->assertSessionHasNoErrors();
});
