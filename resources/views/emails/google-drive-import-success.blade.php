@component('mail::message')

{{ __('mail.common.greeting', ['name' => $user->name]) }}

{{ __('mail.google_drive_import_success.intro') }}

- {{ $config->folder_name ? __('mail.google_drive_import_success.folder', ['folder' => $config->folder_name]) : __('mail.google_drive_import_success.folder_unnamed', ['url' => 'https://drive.google.com/drive/folders/' . rawurlencode($config->folder_id)]) }}
- {{ __('mail.google_drive_import_success.imported', ['count' => $stats['imported']]) }}
@foreach(['skipped_existing', 'skipped_unsupported', 'skipped_too_large', 'failed_downloads'] as $stat)
@if(!empty($stats[$stat]))
- {{ __('mail.google_drive_import_success.' . $stat, ['count' => $stats[$stat]]) }}
@endif
@endforeach

{{ __('mail.google_drive_import_success.next_action_text') }}

@if(!empty($stats['disposition_failures']))
{{ __('mail.google_drive_import_success.disposition_warning', ['count' => count($stats['disposition_failures'])]) }}
{{ __('mail.google_drive_import_success.disposition_warning_detail') }}
@endif

@component('mail::button', ['url' => route('ai-documents.index')])
{{ __('mail.google_drive_import_success.button_open_documents') }}
@endcomponent

{{ __('mail.common.thanks') }}<br>
{{ config('app.name') }}

@endcomponent
