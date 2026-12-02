<?php

namespace App\Enums;

/**
 * Az App\Services\ClaudeClient hívóit azonosítja a token-használati
 * naplóban (App\Models\AiTokenUsageLog) - lásd /admin/docs/ai-integrations a
 * funkciók teljes leírásáért.
 */
enum AiUsageFeature: string
{
    case SupportChat = 'support_chat';
    case ReportTriage = 'report_triage';
    case AppealDraft = 'appeal_draft';
    case AppealTranslate = 'appeal_translate';
    case TicketTranslate = 'ticket_translate';
    case OpsDigest = 'ops_digest';
    case InfraAdvisor = 'infra_advisor';

    public function label(): string
    {
        return match ($this) {
            self::SupportChat => __('admin.ai_usage.features.support_chat'),
            self::ReportTriage => __('admin.ai_usage.features.report_triage'),
            self::AppealDraft => __('admin.ai_usage.features.appeal_draft'),
            self::AppealTranslate => __('admin.ai_usage.features.appeal_translate'),
            self::TicketTranslate => __('admin.ai_usage.features.ticket_translate'),
            self::OpsDigest => __('admin.ai_usage.features.ops_digest'),
            self::InfraAdvisor => __('admin.ai_usage.features.infra_advisor'),
        };
    }
}
