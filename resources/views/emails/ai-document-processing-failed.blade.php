@component('mail::message')

{{ __('mail.common.greeting', ['name' => $document->user->name]) }}

{{ __('mail.ai_document_processing_failed.intro') }}

@include('emails.partials.ai-document-details')

**{{ __('mail.ai_document_processing_failed.what_to_do') }}**
{{ __('mail.ai_document_processing_failed.reasons.' . $reason) }}

@if($reason === 'credentials')
@component('mail::button', ['url' => route('user.ai-settings'), 'color' => 'error'])
{{ __('mail.ai_document_processing_failed.button_open_settings') }}
@endcomponent
@endif

@component('mail::button', ['url' => route('ai-documents.show', $document->id), 'color' => $reason === 'credentials' ? 'primary' : 'error'])
{{ __('mail.ai_document_processing_failed.button_review_reprocess') }}
@endcomponent

{{ __('mail.common.thanks') }}<br>
{{ config('app.name') }}

@endcomponent
