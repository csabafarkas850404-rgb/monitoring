<?php

namespace App\Http\Requests;

use App\Enums\BillingCustomerType;
use App\Enums\CompanySize;
use App\Enums\ProfileUseCase;
use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A profil mentése (ProfileController::update()): név, fióktípus (magánszemély/cég), cégadatok, weboldal,
 * felhasználási cél, időzóna és a havi riport e-mail kapcsolója.
 */
class UpdateProfileRequest extends FormRequest
{
    private ?Profile $profile = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'account_type' => ['required', Rule::enum(BillingCustomerType::class)],
            'company_name' => ['nullable', 'required_if:account_type,'.BillingCustomerType::Company->value, 'string', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'company_size' => ['nullable', Rule::enum(CompanySize::class)],
            'job_title' => ['nullable', 'string', 'max:100'],
            'use_case' => ['nullable', Rule::enum(ProfileUseCase::class)],
            'timezone' => ['nullable', 'timezone:all'],
            'monthly_report_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => mb_strtolower(__('profile.name_label')),
            'account_type' => mb_strtolower(__('profile.account_type_label')),
            'company_name' => mb_strtolower(__('profile.company_name_label')),
            'website' => mb_strtolower(__('profile.website_label')),
            'company_size' => mb_strtolower(__('profile.company_size_label')),
            'job_title' => mb_strtolower(__('profile.job_title_label')),
            'use_case' => mb_strtolower(__('profile.use_case_label')),
            'timezone' => mb_strtolower(__('profile.timezone_label')),
        ];
    }

    /**
     * A user profilja (vagy egy még nem mentett, üres) - kérésenként egyszer
     * töltjük be, a controller is ezt használja.
     */
    public function profile(): Profile
    {
        return $this->profile ??= $this->user()->profile()->firstOrNew();
    }
}
