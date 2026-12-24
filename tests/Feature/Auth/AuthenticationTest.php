<?php

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrorsIn('email');

    $this->assertGuest();
});

test('spellings of an email the database treats as the same account share one login limit', function () {
    // MySQL's unicode collations ignore zero-width characters when matching; SQLite does not, so mimic it.
    Auth::provider('collated', fn ($app) => new class($app['hash'], User::class) extends EloquentUserProvider
    {
        public function retrieveByCredentials(array $credentials): ?Authenticatable
        {
            $credentials['email'] = str_replace("\u{200B}", '', $credentials['email']);

            return parent::retrieveByCredentials($credentials);
        }
    });
    config(['auth.providers.users.driver' => 'collated']);

    User::factory()->create(['email' => 'emma@example.com']);

    foreach (range(1, 5) as $position) {
        $this->post(route('login.store'), [
            'email' => substr_replace('emma@example.com', "\u{200B}", $position, 0),
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), [
        'email' => 'emma@example.com',
        'password' => 'wrong-password',
    ])->assertTooManyRequests();
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});
