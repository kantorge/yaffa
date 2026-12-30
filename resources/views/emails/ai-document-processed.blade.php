@component('mail::message')

{{ __('mail.common.greeting', ['name' => $document->user->name]) }}

{{ __($autoRecorded ? 'mail.ai_document_processed.intro_auto_recorded' : 'mail.ai_document_processed.intro') }}

@include('emails.partials.ai-document-details')

@if($reviewReason)
**{{ __('mail.ai_document_processed.why_review') }}**
{{ __($reviewReason) }}
@endif

@component('mail::button', ['url' => route('ai-documents.show', $document->id), 'color' => 'success'])
{{ __($autoRecorded ? 'mail.ai_document_processed.button_check_transaction' : 'mail.ai_document_processed.button_review_document') }}
@endcomponent

@if($waitingCount > 1)
{{ __($autoRecorded ? 'mail.ai_document_processed.waiting_count_auto_recorded' : 'mail.ai_document_processed.waiting_count', ['count' => $waitingCount]) }}

@component('mail::button', ['url' => $waitingUrl])
{{ __('mail.ai_document_processed.button_open_waiting') }}
@endcomponent
@endif

{{ __('mail.common.thanks') }}<br>
{{ config('app.name') }}

@endcomponent
