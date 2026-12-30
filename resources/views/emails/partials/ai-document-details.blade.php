@if($document->document_kind && Lang::has('mail.document_kinds.' . $document->document_kind))
- {{ __('mail.labels.document_kind') }}: {{ Lang::get('mail.document_kinds.' . $document->document_kind) }}
@endif
- {{ __('mail.labels.source_type') }}: {{ App\Enums\AiDocumentSource::tryFrom($document->source_type)?->label() ?? $document->source_type }}
- {{ __('mail.labels.submitted') }}: {{ $document->created_at->locale(app()->getLocale())->isoFormat('LL') }}
@if(!empty($transactionType))
- {{ __('mail.labels.type') }}: {{ Lang::get('mail.transaction_types.' . $transactionType) }}
@endif
