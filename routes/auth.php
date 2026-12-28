<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Pas d'inscription libre : les comptes sont créés par les admins iresam
// (import CSV ou fiche PG), et le PG reçoit un lien pour choisir son mot de passe.

Route::middleware('guest')->group(function () {
    Volt::route('login', 'auth.login')->name('login');
    Volt::route('forgot-password', 'auth.forgot-password')->name('password.request');
});

// Hors de « guest » : un PG encore connecté sur son téléphone doit pouvoir ouvrir le lien reçu par mail
// (il a oublié son mot de passe et en a besoin pour envoyer de l'argent ou changer d'adresse).
Volt::route('reset-password/{token}', 'auth.reset-password')->name('password.reset');

Route::middleware('auth')->group(function () {
    Volt::route('confirm-password', 'auth.confirm-password')->name('password.confirm');
});

Route::post('logout', Logout::class)->name('logout');
