@extends('admin.layout')
@section('title', 'Roles')
@section('content')
<p class="small"><a href="/admin/staff">&larr; Staff</a></p>
<h1>Roles and access</h1>
<p class="small muted">Each role gets a level per area: <strong>None</strong> (hidden), <strong>View</strong> (can look) or <strong>Edit</strong> (can change). Staff, roles, switches, social connections, security and downloads are always yours only.</p>

@php
    $areas = \App\Support\Access::AREAS;
    $viewOnly = \App\Support\Access::VIEW_ONLY;
@endphp

@foreach ($roles as $role)
    <section class="a-card" id="role-{{ $role->id }}">
        <form method="post" action="/admin/roles/{{ $role->id }}">@csrf
            <div class="a-head"><h2>{{ $role->name }}</h2><span class="a-chip">{{ $role->users_count }} {{ \Illuminate\Support\Str::plural('person', $role->users_count) }}</span></div>
            @include('admin.role-fields', ['role' => $role, 'areas' => $areas, 'viewOnly' => $viewOnly, 'p' => 'r'.$role->id])
            <div class="a-actions mt"><button class="a-btn sm">Save</button></div>
        </form>
        @if ($role->users_count === 0)
            <form method="post" action="/admin/roles/{{ $role->id }}/delete" class="mt" data-confirm="Delete the role {{ $role->name }}?">@csrf<button class="a-link small">Delete role</button></form>
        @endif
    </section>
@endforeach

<section class="a-card">
    <h2><i class="fas fa-plus"></i> New role</h2>
    <form method="post" action="/admin/roles">@csrf
        @include('admin.role-fields', ['role' => null, 'areas' => $areas, 'viewOnly' => $viewOnly, 'p' => 'new'])
        <button class="a-btn mt">Add role</button>
    </form>
</section>
@endsection
