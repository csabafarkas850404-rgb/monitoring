@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.users.what')" :how="__('admin.help.users.how')" :when="__('admin.help.users.when')" />

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.users.search_title') }}</div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.users.index') }}" class="row g-3 align-items-end">
                <div class="col-12">
                    <x-required-note class="mb-2" />
                </div>
                <div class="col-md-10">
                    <x-input-label for="user_query" class="form-label" required>{{ __('admin.users.search_title') }}</x-input-label>
                    <input type="text" name="user_query" id="user_query" class="form-control" value="{{ $userQuery }}"
                           placeholder="{{ __('admin.users.search_placeholder') }}" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">{{ __('admin.users.search') }}</button>
                </div>
            </form>
        </div>
    </div>

    <p class="mb-4"><a href="{{ route('admin.users.deleted-data') }}"><i class="bi bi-shield-check" aria-hidden="true"></i> {{ __('admin.deleted_data.link_from_users') }}</a></p>

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.users.create_title') }}</div>
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <form method="POST" action="{{ route('admin.users.store') }}" class="row g-3">
                @csrf
                <div class="col-12">
                    <x-required-note class="mb-0" />
                </div>
                <div class="col-md-4">
                    <x-input-label for="create_name" class="form-label" required>{{ __('admin.users.create_name_label') }}</x-input-label>
                    <input type="text" name="name" id="create_name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="col-md-4">
                    <x-input-label for="create_email" class="form-label" required>{{ __('admin.users.create_email_label') }}</x-input-label>
                    <input type="email" name="email" id="create_email" class="form-control" value="{{ old('email') }}" required>
                </div>
                <div class="col-md-4">
                    <x-input-label for="create_country_code" class="form-label" required>{{ __('admin.users.create_country_label') }}</x-input-label>
                    <select name="country_code" id="create_country_code" class="form-select" required>
                        @foreach (\App\Models\LegalCountry::getCountryCodes() as $countryCode)
                            <option value="{{ $countryCode }}" @selected(old('country_code') === $countryCode)>
                                {{ \App\Support\Localization::countryName($countryCode) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12">
                    <div class="form-check">
                        <input type="checkbox" name="create_profile" value="1" id="create_profile" class="form-check-input"
                               @checked(old('create_profile')) onchange="document.getElementById('create-profile-fields').classList.toggle('d-none', !this.checked)">
                        <label for="create_profile" class="form-check-label">{{ __('admin.users.create_profile_checkbox') }}</label>
                    </div>
                </div>

                <div id="create-profile-fields" class="col-12 row g-3 {{ old('create_profile') ? '' : 'd-none' }}">
                    <div class="col-md-4">
                        <x-input-label for="create_gender" class="form-label">{{ __('admin.users.create_gender_label') }}</x-input-label>
                        <select name="gender" id="create_gender" class="form-select">
                            <option value="">{{ __('admin.users.none') }}</option>
                            @foreach (\App\Enums\Gender::cases() as $genderOption)
                                <option value="{{ $genderOption->value }}" @selected(old('gender') === $genderOption->value)>
                                    {{ $genderOption->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <x-input-label for="create_birthdate" class="form-label">{{ __('admin.users.create_birthdate_label') }}</x-input-label>
                        <input type="date" name="birthdate" id="create_birthdate" class="form-control" value="{{ old('birthdate') }}">
                    </div>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">{{ __('admin.users.create_button') }}</button>
                </div>
            </form>
        </div>
    </div>

    @if($userQuery)
        @if($candidates->isNotEmpty())
            <div class="card mb-4">
                <div class="card-header">{{ __('admin.users.candidates_title', ['count' => $candidates->count()]) }}</div>
                <div class="card-body">
                    @if($candidatesTruncated)
                        <div class="alert alert-info">{{ __('admin.users.candidates_truncated', ['count' => $candidates->count()]) }}</div>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">ID</th>
                                    <th scope="col">{{ __('admin.users.tile_name') }}</th>
                                    <th scope="col">{{ __('admin.users.tile_email') }}</th>
                                    <th scope="col">{{ __('admin.users.tile_role') }}</th>
                                    <th scope="col"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($candidates as $candidate)
                                    <tr>
                                        <td class="text-muted">{{ $candidate->id }}</td>
                                        <td>{{ $candidate->name }}</td>
                                        <td>{{ $candidate->email }}</td>
                                        <td>{{ $candidate->role->label() }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('admin.users.index', ['user_query' => $candidate->id]) }}" class="btn btn-sm btn-primary">{{ __('admin.users.candidate_open') }}</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @elseif(! $foundUser)
            <div class="alert alert-warning">{{ __('admin.users.user_not_found') }}</div>
        @else
            @php
                $profile = $foundUser->profile;
                $yesNo = fn (bool $value) => $value ? __('admin.users.yes') : __('admin.users.no');
            @endphp

            <div class="row">
                <div class="col-lg-7 mb-4">
                    <div class="card h-100">
                        <div class="card-header">{{ __('admin.users.tile_title') }}</div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-5">{{ __('admin.users.tile_id') }}</dt>
                                <dd class="col-sm-7">{{ $foundUser->id }}</dd>

                                <dt class="col-sm-5">{{ __('admin.users.tile_name') }}</dt>
                                <dd class="col-sm-7">{{ $foundUser->name }}</dd>

                                <dt class="col-sm-5">{{ __('admin.users.tile_email') }}</dt>
                                <dd class="col-sm-7">{{ $foundUser->email }}</dd>

                                @if($foundUser->pending_email)
                                    <dt class="col-sm-5">{{ __('admin.users.tile_pending_email') }}</dt>
                                    <dd class="col-sm-7">{{ $foundUser->pending_email }}</dd>
                                @endif

                                <dt class="col-sm-5">{{ __('admin.users.tile_email_verified') }}</dt>
                                <dd class="col-sm-7">
                                    {{ $yesNo((bool) $foundUser->email_verified_at) }}
                                    @if($foundUser->email_verified_at)
                                        <span class="text-muted small">({{ $foundUser->email_verified_at->format('Y.m.d. H:i') }})</span>
                                    @endif
                                </dd>

                                <dt class="col-sm-5">{{ __('admin.users.tile_registered_at') }}</dt>
                                <dd class="col-sm-7">{{ $foundUser->created_at->format('Y.m.d. H:i') }}</dd>

                                <dt class="col-sm-5">{{ __('admin.users.tile_role') }}</dt>
                                <dd class="col-sm-7">{{ $foundUser->role->label() }}</dd>

                                <dt class="col-sm-5">{{ __('admin.users.tile_locale') }}</dt>
                                <dd class="col-sm-7">{{ $foundUser->locale ?: __('admin.users.none') }}</dd>

                                <dt class="col-sm-5">{{ __('admin.users.tile_region') }}</dt>
                                <dd class="col-sm-7">{{ $foundUser->default_region_code ?: __('admin.users.none') }}</dd>

                                @if($foundUser->restricted_at)
                                    <dt class="col-sm-5">{{ __('admin.users.tile_restricted') }}</dt>
                                    <dd class="col-sm-7">{{ $yesNo(true) }}</dd>
                                @endif

                                @if($foundUser->suspended_at)
                                    <dt class="col-sm-5">{{ __('admin.users.tile_suspended') }}</dt>
                                    <dd class="col-sm-7">{{ $yesNo(true) }}</dd>

                                    <dt class="col-sm-5">{{ __('admin.users.tile_suspension_reason') }}</dt>
                                    <dd class="col-sm-7">{{ $foundUser->suspension_reason }}</dd>
                                @endif
                            </dl>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5 mb-4">
                    <div class="card h-100">
                        <div class="card-header">{{ __('admin.users.profile_title') }}</div>
                        <div class="card-body">
                            @if(! $profile)
                                <p class="mb-0 text-muted">{{ __('admin.users.profile_none') }}</p>
                            @else
                                @if($profile->avatarUrl())
                                    <img src="{{ $profile->avatarUrl() }}" alt="{{ $foundUser->name }}" class="rounded-circle mb-3" width="72" height="72" style="object-fit: cover;">
                                @endif
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">{{ __('admin.users.profile_gender') }}</dt>
                                    <dd class="col-sm-7">{{ $profile->gender?->label() ?? __('admin.users.none') }}</dd>

                                    <dt class="col-sm-5">{{ __('admin.users.profile_birthdate') }}</dt>
                                    <dd class="col-sm-7">{{ $profile->birthdate?->format('Y.m.d.') ?? __('admin.users.none') }}</dd>
                                </dl>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">{{ __('admin.users.actions_title') }}</div>
                <div class="card-body d-flex flex-wrap gap-2">
                    @if(! $foundUser->email_verified_at)
                        @php
                            $signInMethods = collect()
                                ->when($foundUser->password !== null, fn ($c) => $c->push(__('admin.users.activate_method_password')))
                                ->when($foundUser->phone_hash !== null, fn ($c) => $c->push(__('admin.users.activate_method_phone')))
                                ->merge($foundUser->socialAccounts->pluck('provider')->map(fn ($provider) => __('account.sign_in_method_'.$provider)));
                        @endphp
                        <form method="POST" action="{{ route('admin.users.activate', $foundUser) }}" class="w-100 border rounded p-2">
                            @csrf
                            <div class="alert alert-warning small mb-2">
                                {{ __('admin.users.activate_warning', ['methods' => $signInMethods->isEmpty() ? __('admin.users.activate_no_methods') : $signInMethods->implode(', ')]) }}
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="confirm_email_ownership" value="1" id="confirm_email_ownership">
                                <label class="form-check-label" for="confirm_email_ownership">{{ __('admin.users.activate_confirm_label') }}</label>
                            </div>
                            <button type="submit" class="btn btn-outline-success">{{ __('admin.users.activate_button') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.users.send-verification', $foundUser) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary">{{ __('admin.users.send_verification_button') }}</button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('admin.users.send-password-reset', $foundUser) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">{{ __('admin.users.send_password_reset_button') }}</button>
                    </form>

                    <form method="POST" action="{{ route('admin.users.clear-cache', $foundUser) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">{{ __('admin.users.clear_cache_button') }}</button>
                    </form>

                    @if($foundUser->id !== auth()->id() && auth()->user()->role->canManageAccountOf($foundUser->role))
                        <form method="POST" action="{{ route('admin.users.impersonate', $foundUser) }}"
                              onsubmit="return confirm(@js(__('admin.users.impersonate_confirm')))">
                            @csrf
                            <button type="submit" class="btn btn-outline-dark">{{ __('admin.users.impersonate_button') }}</button>
                        </form>

                        <form method="POST" action="{{ route('admin.users.destroy', $foundUser) }}"
                              onsubmit="return confirm(@js(__('admin.users.delete_confirm')))">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger">{{ __('admin.users.delete_button') }}</button>
                        </form>
                    @endif
                </div>
            </div>

            @if($foundUser->id !== auth()->id() && auth()->user()->role->canChangeRoleOf($foundUser->role))
                <div class="card mt-4">
                    <div class="card-header">{{ __('admin.users.role_title') }}</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.users.update-role', $foundUser) }}" class="row g-3 align-items-end">
                            @csrf
                            <div class="col-md-6">
                                <x-input-label for="role" class="form-label" required>{{ __('admin.users.role_select_label') }}</x-input-label>
                                <select name="role" id="role" class="form-select" required>
                                    @foreach (auth()->user()->role->assignableRoles() as $role)
                                        <option value="{{ $role->value }}" @selected($foundUser->role === $role)>{{ $role->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-primary w-100">{{ __('admin.users.role_update_button') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        @endif
    @endif
</div>
@endsection
