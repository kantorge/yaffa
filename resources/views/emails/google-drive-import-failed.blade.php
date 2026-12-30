@component('mail::message')

{{ __('mail.common.greeting', ['name' => $user->name]) }}

{{ $config->folder_name ? __('mail.google_drive_import_failed.intro', ['folder' => $config->folder_name]) : __('mail.google_drive_import_failed.intro_unnamed_folder', ['url' => 'https://drive.google.com/drive/folders/' . rawurlencode($config->folder_id)]) }}

@if($config->enabled && $isManual)
{{ __('mail.google_drive_import_failed.restart_manual') }}
@elseif($config->enabled)
{{ __('mail.google_drive_import_failed.will_retry', ['count' => (int) $config->error_count]) }}
@else
{{ __('mail.google_drive_import_failed.disabled') }}
@endif

{{ __('mail.google_drive_import_failed.details_hint') }}

@component('mail::button', ['url' => route('user.ai-settings')])
{{ __('mail.google_drive_import_failed.button_open_settings') }}
@endcomponent

{{ __('mail.common.thanks') }}<br>
{{ config('app.name') }}

@endcomponent
