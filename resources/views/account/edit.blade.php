@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('account.title')])
    <div class="row g-4">
        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-envelope admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.email_title') }}</h5>
                    <p class="mb-2">
                        <strong>{{ __('account.email_current') }}:</strong> {{ auth()->user()->email }}
                    </p>

                    @if (auth()->user()->pending_email)
                        <div class="alert alert-info d-flex justify-content-between align-items-center">
                            <span>{{ __('account.email_pending', ['email' => auth()->user()->pending_email]) }}</span>
                            <form method="POST" action="{{ route('account.email.cancel-pending') }}" class="mb-0">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">
                                    {{ __('account.email_cancel_pending_button') }}
                                </button>
                            </form>
                        </div>
                    @endif

                    @if ($needsIdentityConfirmation)
                        @include('account.partials.confirm-identity')
                    @else
                    <form method="POST" action="{{ route('account.email.update') }}">
                        @csrf
                        @method('PATCH')

                        <x-required-note />

                        <div class="mb-3">
                            <x-input-label for="email" class="form-label" required>{{ __('account.email_new_label') }}</x-input-label>
                            <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror"
                                   value="{{ old('email') }}" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                            <x-field-error field="email" />
                        </div>

                        <div class="mb-3">
                            <x-input-label for="email_confirmation" class="form-label" required>{{ __('account.email_new_confirm_label') }}</x-input-label>
                            <input type="email" name="email_confirmation" id="email_confirmation" class="form-control"
                                   autocomplete="off" onpaste="return false" ondrop="return false" required>
                        </div>

                        {{-- Jelszó nélküli fióknál a password.confirm oldal emailben
                             küldött kóddal azonosít újra (lásd AccountController::
                             currentPasswordRules()). --}}
                        {{-- autocomplete="new-password" az összes jelszómezőn: a böngésző
                             jelszókezelője így nem tölti be ide a mentett jelszót
                             (az autocomplete="off"-ot jelszómezőn a Chrome figyelmen
                             kívül hagyja) - a jelenlegi jelszót a usernek kell beírnia. --}}
                        @if ($hasPassword)
                            <div class="mb-3">
                                <x-input-label for="email_current_password" class="form-label" required>{{ __('account.email_current_password_label') }}</x-input-label>
                                <x-password-input name="current_password" id="email_current_password" autocomplete="new-password"
                                       :class="$errors->has('current_password') ? 'is-invalid' : ''" required
                                       :aria-invalid="$errors->has('current_password') ? 'true' : null"
                                       :aria-describedby="$errors->has('current_password') ? 'email_current_password-error' : null" />
                                <x-field-error field="current_password" id="email_current_password-error" />
                            </div>
                        @endif

                        <button type="submit" class="btn btn-primary">{{ __('account.email_save_button') }}</button>
                    </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-key admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.sign_in_methods_title') }}</h5>
                    <p>{{ __('account.sign_in_methods_intro') }}</p>
                    <ul class="list-unstyled mb-0" data-sign-in-methods>
                        @if ($hasPassword)
                            <li class="d-flex align-items-center gap-2 mb-2">
                                <i class="bi bi-envelope-at" aria-hidden="true"></i>
                                <span>{{ __('account.sign_in_method_password') }}</span>
                            </li>
                        @endif
                        @foreach ($socialAccounts as $socialAccount)
                            <li class="d-flex align-items-center gap-2 mb-2" data-provider="{{ $socialAccount->provider }}">
                                <i class="bi bi-{{ $socialAccount->provider }}" aria-hidden="true"></i>
                                <span>
                                    {{ __('account.sign_in_method_' . $socialAccount->provider) }}
                                    <small class="text-muted">({{ __('account.sign_in_method_since', ['date' => $socialAccount->created_at->format('Y.m.d.')]) }})</small>
                                </span>
                                <form method="POST" action="{{ route('account.social.destroy', $socialAccount->id) }}" class="ms-auto mb-0"
                                      onsubmit="return confirm(@js(__('account.social_unlink_confirm', ['provider' => __('account.sign_in_method_' . $socialAccount->provider)])))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('account.social_unlink_button') }}</button>
                                </form>
                            </li>
                        @endforeach
                        @if (auth()->user()->phone)
                            <li class="d-flex align-items-center gap-2 mb-2" data-sign-in-method="phone">
                                <i class="bi bi-phone" aria-hidden="true"></i>
                                <span>
                                    {{ __('account.sign_in_method_phone', ['phone' => \App\Support\PhoneNumber::mask(auth()->user()->phone)]) }}
                                    <small class="text-muted">({{ __('account.sign_in_method_since', ['date' => auth()->user()->phone_verified_at->format('Y.m.d.')]) }})</small>
                                </span>
                                <form method="POST" action="{{ route('account.phone.destroy') }}" class="ms-auto mb-0" onsubmit="return confirm(@js(__('account.phone_remove_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('account.phone_remove_button') }}</button>
                                </form>
                            </li>
                        @endif
                    </ul>

                    @if (! auth()->user()->phone && \App\Support\LoginMethods::isEnabled('sms'))
                        <a href="{{ route('account.phone.show') }}" class="btn btn-sm btn-outline-primary mt-2">
                            <i class="bi bi-phone" aria-hidden="true"></i> {{ __('account.phone_add_button') }}
                        </a>
                    @endif
                    {{-- Összekötés: ugyanaz az OAuth-kör, mint a belépésnél (lásd SocialLoginController::connect()). --}}
                    @foreach (\App\Support\LoginMethods::enabledSocialProviders() as $provider)
                        @unless ($socialAccounts->contains('provider', $provider))
                            <form method="POST" action="{{ route('account.social.connect', $provider) }}" class="d-inline-block mt-2 mb-0" data-social-connect="{{ $provider }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-{{ $provider }}" aria-hidden="true"></i> {{ __('account.social_connect_button', ['provider' => __('account.sign_in_method_' . $provider)]) }}
                                </button>
                            </form>
                        @endunless
                    @endforeach
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-shield-lock admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ $hasPassword ? __('account.password_title') : __('account.password_set_title') }}</h5>
                    @unless ($hasPassword)
                        <p class="text-muted">{{ __('account.password_set_intro') }}</p>
                    @endunless
                    @if ($needsIdentityConfirmation)
                        @include('account.partials.confirm-identity')
                    @else
                    <form method="POST" action="{{ route('account.password.update') }}">
                        @csrf
                        @method('PATCH')

                        <x-required-note />

                        @if ($hasPassword)
                            <div class="mb-3">
                                <x-input-label for="current_password" class="form-label" required>{{ __('account.password_current_label') }}</x-input-label>
                                <x-password-input name="current_password" id="current_password" autocomplete="new-password"
                                       :class="$errors->has('current_password') ? 'is-invalid' : ''" required
                                       :aria-invalid="$errors->has('current_password') ? 'true' : null"
                                       :aria-describedby="$errors->has('current_password') ? 'current_password-error' : null" />
                                <x-field-error field="current_password" />
                            </div>
                        @endif

                        <div class="mb-3">
                            <x-input-label for="password" class="form-label" required>{{ __('account.password_new_label') }}</x-input-label>
                            <x-password-input name="password" id="password" autocomplete="new-password"
                                   :class="$errors->has('password') ? 'is-invalid' : ''" required
                                   :aria-invalid="$errors->has('password') ? 'true' : null"
                                   :aria-describedby="$errors->has('password') ? 'password-error' : null" />
                            <x-field-error field="password" />
                        </div>

                        <div class="mb-3">
                            <x-input-label for="password_confirmation" class="form-label" required>{{ __('account.password_confirm_label') }}</x-input-label>
                            <x-password-input name="password_confirmation" id="password_confirmation" autocomplete="new-password" required />
                        </div>

                        <button type="submit" class="btn btn-primary">{{ $hasPassword ? __('account.password_save_button') : __('account.password_set_button') }}</button>
                    </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- A "Helyzet megosztása" és a "Push értesítések" kártya átkerült
             a /notifications oldalra (lásd resources/views/notifications/
             index.blade.php) - mindkettő egy böngésző-engedélyt igénylő,
             háttérben futó funkciót kapcsol be/ki, ezért oda kerültek a
             harang-ikon melletti "Értesítések és helyzetmegosztás" oldalra,
             nem a fiók-adatok (email/jelszó/export/törlés) közé. --}}
        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-palette admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.preferences_title') }}</h5>

                    <div class="mb-3">
                        <span class="form-label d-block">{{ __('common.toggle_theme') }}</span>
                        <button type="button" id="theme-toggle" class="btn btn-outline-secondary" aria-label="{{ __('common.toggle_theme') }}" title="{{ __('common.toggle_theme') }}">
                            <i class="bi bi-moon-stars" data-theme-icon="dark"></i>
                            <i class="bi bi-sun-fill d-none" data-theme-icon="light"></i>
                            <span class="ms-1">{{ __('common.toggle_theme') }}</span>
                        </button>
                    </div>

                    <x-language-selector />
                </div>
            </div>
        </div>

        @if (app(\App\Services\MfaService::class)->isRequiredFor(auth()->user()) && app(\App\Services\MfaService::class)->isMethodAllowed('totp'))
            <div class="col-12 col-md-6">
                <div class="card h-100 admin-dash-card">
                    <i class="bi bi-shield-lock admin-dash-card-icon"></i>
                    <div class="card-body">
                        <h5 class="card-title text-primary">{{ __('mfa.account_card_title') }}</h5>
                        <p>{{ __('mfa.account_card_text') }}</p>
                        <a href="{{ route('mfa.totp.show') }}" class="btn btn-outline-secondary">{{ __('mfa.account_card_link') }}</a>
                    </div>
                </div>
            </div>
        @endif

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-slash-circle admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.blocked_users_title') }}</h5>
                    <p>{{ trans_choice('account.blocked_users_count', $blockedUsersCount, ['count' => $blockedUsersCount]) }}</p>
                    <a href="{{ route('account.blocked-users') }}" class="btn btn-outline-secondary">
                        {{ __('account.blocked_users_manage_button') }}
                    </a>
                </div>
            </div>
        </div>

        {{-- Csak akkor, ha az országára publikált marketing hozzájárulás van -
             különben nincs mihez hozzájárulni. A visszavonás a jogi elfogadási
             naplóba is bekerül (LegalComplianceService::withdrawMarketingConsent()). --}}
        @if ($marketingConsentDocument)
            <div class="col-12 col-md-6">
                <div class="card h-100 admin-dash-card" data-marketing-consent>
                    <i class="bi bi-megaphone admin-dash-card-icon"></i>
                    <div class="card-body">
                        <h5 class="card-title text-primary">{{ __('account.marketing_consent_title') }}</h5>
                        <p>{{ __('account.marketing_consent_intro') }}
                            <a href="{{ $marketingConsentDocument['route'] ?? route('legal-compliance::documents.list', ['type' => 'marketing_consent']) }}" target="_blank" rel="noopener">{{ __('account.marketing_consent_document_link') }}</a>
                        </p>
                        @if ($marketingConsentVersion)
                            <p class="small"><i class="bi bi-check-circle text-success" aria-hidden="true"></i> {{ __('account.marketing_consent_status_granted', ['version' => $marketingConsentVersion]) }}</p>
                            <form method="POST" action="{{ route('account.marketing-consent.destroy') }}" class="mb-0"
                                  onsubmit="return confirm(@js(__('account.marketing_consent_withdraw_confirm')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">{{ __('account.marketing_consent_withdraw_button') }}</button>
                            </form>
                        @else
                            <p class="small text-muted">{{ __('account.marketing_consent_status_none') }}</p>
                            <form method="POST" action="{{ route('account.marketing-consent.store') }}" class="mb-0">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary">{{ __('account.marketing_consent_grant_button') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card" data-legal-card>
                <i class="bi bi-file-earmark-text admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.legal_title') }}</h5>
                    <p>{{ __('account.legal_intro') }}</p>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('legal-compliance::history') }}" class="btn btn-outline-secondary">{{ __('account.legal_history_button') }}</a>
                        <a href="{{ route('legal-compliance::documents') }}" class="btn btn-outline-secondary">{{ __('legal-compliance.footer_link') }}</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-download admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.export_title') }}</h5>
                    <p>{{ __('account.export_intro') }}</p>
                    {{-- Az export aszinkron (GenerateAccountExportJob): a gomb csak kéri, a kész fájlt a letöltő
                         útvonal adja, és e-mail is jelzi. A lejárt/kész állapot a modell isDownloadable()-jéből jön. --}}
                    @if ($accountExport?->isDownloadable())
                        <p class="small text-muted mb-2" data-export-ready>{{ __('account.export_ready', ['date' => $accountExport->expires_at->timezone(config('app.timezone'))->format('Y.m.d. H:i')]) }}</p>
                        <a href="{{ route('account.export.download') }}" data-turbo="false" class="btn btn-outline-secondary mb-2">
                            {{ __('account.export_data') }}
                        </a>
                    @elseif ($accountExport?->isInProgress())
                        <p class="small text-muted mb-2" data-export-pending><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('account.export_pending') }}</p>
                    @elseif ($accountExport?->status === \App\Enums\AccountExportStatus::Failed)
                        <p class="small text-danger mb-2" data-export-failed>{{ __('account.export_failed') }}</p>
                    @endif
                    <form method="POST" action="{{ route('account.export') }}" id="account-export-form" class="mb-0">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary" @disabled($accountExport?->isInProgress())>
                            {{ $accountExport?->isDownloadable() ? __('account.export_request_again') : ($accountExport?->status === \App\Enums\AccountExportStatus::Failed ? __('account.export_retry') : __('account.export_request')) }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-exclamation-triangle admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-danger-emphasis">{{ __('account.danger_zone') }}</h5>
                    <p>
                        {{ __('account.delete_warning') }}
                    </p>
                    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#delete-account-modal">
                        {{ __('account.delete_button') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="delete-account-modal" @error('acknowledge_deletion') data-auto-open-modal @enderror tabindex="-1" role="dialog" aria-labelledby="delete-account-modal-title" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('account.destroy') }}">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h5 class="modal-title text-danger-emphasis" id="delete-account-modal-title">{{ __('account.danger_zone') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('common.close') }}"></button>
                </div>
                <div class="modal-body">
                    <p>{{ __('account.delete_confirm') }}</p>

                    <h6>{{ __('account.delete_what_happens_title') }}</h6>
                    <ul class="small">
                        <li>{{ __('account.delete_item_personal_data') }}</li>
                        <li>{{ __('account.delete_item_retained') }}</li>
                        <li>{{ __('account.delete_email_retention', ['months' => config('abuse-blocklist.retention_months')]) }}</li>
                    </ul>

                    @if ($activeSubscriptions !== [])
                        <div class="alert alert-warning small" role="note">
                            <strong>{{ __('account.delete_subscription_title') }}</strong>
                            <div>{{ __('account.delete_subscription_text', ['plans' => collect($activeSubscriptions)->pluck('label')->implode(', ')]) }}</div>

                            @if (collect($activeSubscriptions)->contains('withinWithdrawalWindow', true))
                                <div class="mt-2">
                                    {{ __('account.delete_withdrawal_text', ['days' => \App\Services\RefundPolicies\EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS]) }}
                                    <a href="{{ route('subscription.withdrawal.show') }}">{{ __('account.delete_withdrawal_link') }}</a>
                                </div>
                            @endif
                        </div>
                    @endif

                    <p class="small text-muted">
                        {{ __('account.delete_alternatives') }}
                        @if ($accountExport?->isDownloadable())
                            <a href="{{ route('account.export.download') }}" data-turbo="false">{{ __('account.export_data') }}</a>
                        @else
                            <button type="submit" form="account-export-form" class="btn btn-link p-0 align-baseline" @disabled($accountExport?->isInProgress())>{{ __('account.export_request') }}</button>
                        @endif
                        @if ($activeSubscriptions !== [])
                            &middot; <a href="{{ route('subscription.index') }}">{{ __('account.delete_cancel_subscription_only') }}</a>
                        @endif
                    </p>

                    <div class="form-check">
                        <input class="form-check-input @error('acknowledge_deletion') is-invalid @enderror" type="checkbox" name="acknowledge_deletion" id="acknowledge_deletion" value="1" required @error('acknowledge_deletion') aria-invalid="true" aria-describedby="acknowledge_deletion-error" @enderror>
                        <label class="form-check-label" for="acknowledge_deletion">
                            {{ $activeSubscriptions !== [] ? __('account.delete_acknowledge_subscription') : __('account.delete_acknowledge') }}
                        </label>
                        <x-field-error field="acknowledge_deletion" />
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        {{ __('account.delete_cancel_button') }}
                    </button>
                    <button type="submit" class="btn btn-danger">{{ __('account.delete_button') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
