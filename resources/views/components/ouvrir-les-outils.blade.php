{{-- Admin iresam : ouvrir le mode service d'un rôle, membre ou non. --}}
@props(['role'])
@php
    $pg = auth()->user();
    $ouvrable = $pg->estAdminIresam()
        && app(\App\Domaines\Droits\ModeService::class)->appartenanceDAdmin($pg, $role)->donneUnModeService();
@endphp
@if ($ouvrable)
    <form method="POST" action="{{ route('mode.role') }}" {{ $attributes }}>
        @csrf
        <input type="hidden" name="role_id" value="{{ $role->id }}">
        <flux:button type="submit" size="sm" icon="briefcase" data-test="ouvrir-les-outils">Ouvrir les outils</flux:button>
    </form>
@endif
