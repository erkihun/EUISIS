import type { SettingsField } from '@/lib/settings';

type Match = string[] | ((field: SettingsField) => boolean);

/** A titled card of fields within a settings section. Titles: settings.sections.<section>.<key>(Help). */
type CardDefinition = { key: string; fields: Match };

const ID_CARD_BACK = ['show_return_notice', 'show_card_number', 'show_magnetic_stripe'];
const ID_CARD_VERIFICATION = ['show_qr', 'qr_size', 'verification_url'];

const CARDS: Record<string, CardDefinition[]> = {
    general: [
        { key: 'identity', fields: ['application_name', 'application_name_am', 'application_short_name', 'official_name_en', 'official_name_am', 'organization_name', 'city_name_en', 'city_name_am', 'bureau_name_en', 'bureau_name_am', 'system_environment_label', 'default_dashboard_route'] },
        { key: 'branding', fields: ['identity_system_logo', 'favicon', 'seal'] },
        { key: 'support', fields: ['support_email', 'support_phone', 'help_center_url', 'privacy_policy_url', 'terms_url'] },
        { key: 'login', fields: ['login_page_message_en', 'login_page_message_am', 'login_card_photo_1', 'login_card_photo_2', 'login_card_photo_3'] },
    ],
    localization: [
        { key: 'language', fields: ['default_locale', 'fallback_locale', 'supported_locales'] },
        { key: 'dateTime', fields: ['timezone', 'calendar_system_mode', 'date_format', 'datetime_format', 'first_day_of_week'] },
        { key: 'display', fields: ['number_format', 'organization_name_display', 'employee_name_display'] },
    ],
    notifications: [
        { key: 'channels', fields: ['database_notifications_enabled', 'email_notifications_enabled', 'sms_notifications_enabled', 'telegram_notifications_enabled'] },
        { key: 'events', fields: (field) => field.key.startsWith('notify_') },
        { key: 'delivery', fields: ['notification_retry_attempts', 'notification_queue_name'] },
    ],
    email: [
        { key: 'transport', fields: ['mail_mailer', 'mail_host', 'mail_port', 'mail_encryption'] },
        { key: 'credentials', fields: ['mail_username', 'mail_password'] },
        { key: 'sender', fields: ['mail_from_address', 'mail_from_name'] },
        { key: 'delivery', fields: ['email_test_recipient'] },
    ],
    fayda: [
        { key: 'connection', fields: ['fayda_enabled', 'fayda_client_id', 'fayda_discovery_url', 'fayda_key_id'] },
        { key: 'addresses', fields: ['fayda_issuer', 'fayda_authorization_endpoint', 'fayda_token_endpoint', 'fayda_userinfo_endpoint', 'fayda_jwks_uri'] },
        { key: 'request', fields: ['fayda_claims', 'fayda_acr_values'] },
    ],
    sms: [
        { key: 'provider', fields: ['sms_provider', 'sms_api_url', 'sms_account_id', 'sms_api_key'] },
        { key: 'sender', fields: ['sms_sender_id', 'sms_default_country_code'] },
        { key: 'delivery', fields: ['sms_timeout_seconds', 'sms_rate_limit_per_minute', 'sms_test_phone'] },
    ],
    telegram: [
        { key: 'bot', fields: ['telegram_bot_token', 'telegram_webhook_url'] },
        { key: 'chats', fields: ['telegram_test_chat_id'] },
        { key: 'delivery', fields: ['telegram_timeout_seconds'] },
    ],
    security: [
        { key: 'passwords', fields: (field) => field.key.startsWith('password_') },
        { key: 'signIn', fields: ['session_timeout_minutes', 'max_login_attempts', 'lockout_minutes', 'force_https'] },
        { key: 'mfa', fields: ['mfa_enabled', 'mfa_required_for_all', 'mfa_required_role_ids'] },
        { key: 'uploads', fields: ['max_upload_size_mb', 'allowed_file_types', 'allowed_upload_mime_types'] },
        { key: 'maintenance', fields: (field) => field.key.startsWith('maintenance_banner_') },
        { key: 'protection', fields: ['audit_retention_days', 'sensitive_export_requires_reason', 'api_rate_limit_per_minute', 'verification_rate_limit_per_minute'] },
    ],
    appearance: [
        { key: 'colors', fields: ['primary_color', 'secondary_color', 'accent_color', 'sidebar_color'] },
        { key: 'theme', fields: ['ui_style', 'default_theme', 'allow_user_theme_switching', 'enable_ui_animations'] },
        { key: 'layout', fields: ['table_density', 'button_style', 'card_radius', 'logo_position', 'sidebar_compact_default', 'show_breadcrumbs', 'show_language_switcher'] },
        { key: 'dashboard', fields: ['dashboard_layout', 'dashboard_refresh_seconds', 'default_page_size', 'sticky_table_headers'] },
    ],
    situation_room: [
        { key: 'display', fields: ['default_period', 'top_n', 'cache_seconds'] },
        { key: 'privacy', fields: ['small_cell_threshold'] },
        { key: 'wall', fields: ['wall_refresh_seconds', 'wall_rotation_seconds'] },
        { key: 'attention', fields: ['complaint_open_days', 'tip_off_unassigned_days', 'daily_review_backlog_days', 'field_work_overdue_hours', 'vacancy_rate_percent', 'grievance_overdue_days', 'leave_pending_days', 'report_missing_days'] },
    ],
    intelligence: [
        { key: 'ai', fields: ['ai_enabled', 'ai_provider', 'ai_api_key', 'ai_base_url', 'ai_model', 'ai_timeout_seconds', 'ai_max_input_chars', 'ai_outbound_data_classes'] },
        { key: 'features', fields: ['knowledge_enabled', 'forecasting_enabled', 'runbook_execution_enabled', 'telemetry_enabled'] },
        { key: 'analysis', fields: ['cache_seconds', 'baseline_window_days', 'anomaly_sigma', 'retention_days', 'notify_min_severity'] },
        { key: 'thresholds', fields: ['http_5xx_rate_percent', 'http_p95_latency_ms', 'queue_backlog_jobs', 'queue_oldest_job_minutes', 'failed_jobs_per_hour', 'exception_repeat_count', 'db_latency_ms', 'cache_latency_ms'] },
    ],
    assistant: [
        { key: 'capabilities', fields: ['enabled', 'knowledge_enabled', 'analytics_enabled', 'diagnostics_enabled', 'support_enabled'] },
        { key: 'limits', fields: ['max_message_chars', 'history_window', 'rate_limit_per_minute', 'daily_message_cap', 'retention_days'] },
        { key: 'publicHelp', fields: (field) => field.key.startsWith('public_') },
    ],
    // Global defaults only: template artwork and overrides are edited in ID Card Templates.
    id_cards: [
        { key: 'visibility', fields: (field) => field.type === 'boolean' && ![...ID_CARD_BACK, ...ID_CARD_VERIFICATION].includes(field.key) },
        { key: 'backContent', fields: (field) => /^back_notice_/.test(field.key) || ID_CARD_BACK.includes(field.key) },
        { key: 'verification', fields: ID_CARD_VERIFICATION },
    ],
};

export type FieldCard = { key: string; fields: SettingsField[] };

/**
 * Splits a section's fields into its cards, in registry order within each card.
 * Fields no card claims are collected in a trailing "other" card, so a setting
 * added to the registry is never hidden.
 */
export function cardsFor(section: string, fields: SettingsField[]): FieldCard[] {
    const claimed = new Set<string>();
    const cards = (CARDS[section] ?? []).map(({ key, fields: match }) => {
        const matches = fields.filter((field) => !claimed.has(field.key) && (Array.isArray(match) ? match.includes(field.key) : match(field)));
        matches.forEach((field) => claimed.add(field.key));
        return { key, fields: matches };
    });
    const rest = fields.filter((field) => !claimed.has(field.key));
    return [...cards, { key: 'other', fields: rest }].filter((card) => card.fields.length > 0);
}
