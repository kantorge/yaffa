@extends('template.layouts.page')

@section('title_postfix',  __('Categories'))

@section('content_container_classes', 'container-lg')

@section('content_header', __('Categories'))

@section('content')
@isset($category)
<form
    accept-charset="UTF-8"
    action="{{ route('categories.update', $category->id) }}"
    autocomplete="off"
    method="POST"
>
@method('PATCH')
@else
<form
    accept-charset="UTF-8"
    action="{{ route('categories.store') }}"
    autocomplete="off"
    method="POST"
>
@endisset

@php
    $previousUrl = url()->previous();
    $currentUrl = url()->current();
    $cancelUrl = $previousUrl && $previousUrl !== $currentUrl
        ? $previousUrl
        : route('categories.index');
@endphp

    <div class="card">
        <div class="card-header">
            <div class="card-title">
                @isset($category->id)
                    {{ __('Edit category') }}
                @else
                    {{ __('Add new category') }}
                @endisset
            </div>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <label for="name" class="col-form-label col-sm-3">
                    {{ __('Name') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="name"
                        name="name"
                        type="text"
                        value="{{old('name', $category->name ?? '' )}}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-form-label col-sm-3 pt-0">
                    <span id="status_label">{{ __('Status') }}</span>
                    <x-help-popover
                        id="active-help"
                        :subject="__('Status')"
                        :content="__('Inactive categories cannot be selected when entering transactions.')"
                    />
                </div>
                <div class="col-sm-9" role="group" aria-labelledby="status_label">
                    <div class="form-check">
                        <input
                            id="active"
                            class="form-check-input"
                            name="active"
                            type="checkbox"
                            value="1"
                            @checked(old() ? old('active') == '1' : ($category->active ?? true))
                            aria-describedby="active-help"
                        >
                        <label for="active" class="form-check-label">{{ __('Active') }}</label>
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-form-label col-sm-3">
                    <label for="description" class="mb-0">{{ __('Description') }}</label>
                    <x-help-popover
                        id="description-help"
                        :subject="__('Description')"
                        :content="__('The description helps AI to better match transactions to this category during document processing.')"
                    />
                </div>
                <div class="col-sm-9">
                    <textarea
                        class="form-control"
                        id="description"
                        name="description"
                        rows="3"
                        aria-describedby="description-help"
                    >{{ old('description', $category->description ?? '') }}</textarea>
                </div>
            </div>

            <div class="row mb-3">
                <label for="parent_id" class="col-form-label col-sm-3">
                    {{ __('Parent category') }}
                </label>
                <div class="col-sm-9">
                    <select
                        class="form-select"
                        id="parent_id"
                        name="parent_id"
                        @disabled($parentLocked)
                        @if ($parentLocked) aria-describedby="parent_id_status" @endif
                        placeholder="{{ __('Parent category') }}"
                    >
                        <option value=''>{{ __('< No parent category >') }}</option>
                        @foreach($parents as $id => $name)
                            <option
                                value="{{ $id }}"
                                data-suggestions-off="{{ in_array($id, $parentsSuggestionsOff) ? 1 : 0 }}"
                                @if (old())
                                    @if (old('parent_id') == $id)
                                        selected="selected"
                                    @endif
                                @elseif(isset($category))
                                    @if ($category->parent_id == $id)
                                        selected="selected"
                                    @endif
                                @endif
                            >
                                {{ $name }}
                            </option>
                        @endforeach
                    </select>
                    @if ($parentLocked)
                        <div class="form-text" id="parent_id_status">
                            {{ __('A category with subcategories cannot have a parent category.') }}
                        </div>
                    @endif
                </div>
            </div>

            <div class="row mb-3">
                <div id="default_aggregation_label" class="col-form-label col-sm-3">
                    {{ __('Default aggregation') }}
                </div>
                <div class="col-sm-9">
                    <div class="btn-group" role="group" aria-labelledby="default_aggregation_label">
                        @foreach (['month' => __('Month'), 'quarter' => __('Quarter'), 'year' => __('Year')] as $value => $label)
                            <input
                                type="radio"
                                class="btn-check"
                                name="default_aggregation"
                                id="default_aggregation_{{ $value }}"
                                value="{{ $value }}"
                                @checked(old('default_aggregation', $category->default_aggregation ?? 'month') === $value)
                            >
                            <label class="btn btn-outline-primary" for="default_aggregation_{{ $value }}">{{ $label }}</label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <div id="budget_suggestions_label" class="col-form-label col-sm-3 pt-0">
                    {{ __('Budget suggestions') }}
                </div>
                <div class="col-sm-9" role="group" aria-labelledby="budget_suggestions_label">
                    @php
                        $selectedParentId = old() ? old('parent_id') : ($category->parent_id ?? null);
                        $parentSuggestionsOff = $selectedParentId && in_array((int) $selectedParentId, $parentsSuggestionsOff, true);
                        $ownSuggestions = isset($category) ? ($category->calculate_budget_suggestions ? 1 : 0) : 1;
                        $suggestionsOn = old() ? old('calculate_budget_suggestions') == '1' : $ownSuggestions;
                    @endphp
                    <input type="hidden" id="calculate_budget_suggestions_hidden" name="calculate_budget_suggestions" value="{{ $parentSuggestionsOff && $suggestionsOn ? 1 : 0 }}">
                    <div class="form-check">
                        <input
                            id="calculate_budget_suggestions"
                            class="form-check-input"
                            name="calculate_budget_suggestions"
                            type="checkbox"
                            value="1"
                            @checked($suggestionsOn)
                            @disabled($parentSuggestionsOff)
                            @if ($parentSuggestionsOff) aria-describedby="calculate_budget_suggestions_status" @endif
                        >
                        <label for="calculate_budget_suggestions" class="form-check-label">{{ __('Include in the budget review') }}</label>
                        <div
                            class="form-text"
                            id="calculate_budget_suggestions_status"
                            @if (! $parentSuggestionsOff) hidden @endif
                        >
                            {{ __('Excluded via parent category') }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="row mb-3">
                <label for="tag_requirement" class="col-form-label col-sm-3">
                    {{ __('Tag requirement') }}
                </label>
                <div class="col-sm-9">
                    @php
                        $currentTagRequirement = old('tag_requirement', isset($category) ? $category->tag_requirement->value : 'none');
                    @endphp
                    <select class="form-select" id="tag_requirement" name="tag_requirement" aria-describedby="tag_requirement_help">
                        <option value="none" @selected($currentTagRequirement === 'none')>{{ __('No tag required') }}</option>
                        <option value="required" @selected($currentTagRequirement === 'required')>{{ __('Remind me to tag') }}</option>
                        <option value="required_nil" @selected($currentTagRequirement === 'required_nil')>{{ __('Tag as a claim (should balance to zero)') }}</option>
                    </select>
                    <div class="form-text" id="tag_requirement_help">
                        <div>
                            <strong>{{ __('Remind me to tag') }}:</strong>
                            {{ __('For extra context, such as the name of a trip. The tag does not have to balance to zero.') }}
                        </div>
                        <div>
                            <strong>{{ __('Tag as a claim (should balance to zero)') }}:</strong>
                            {{ __('For spending you expect to get back, such as a work expense or a family loan. Only these tags are listed on the "Open recharge tags" report.') }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            @csrf

            <a href="{{ $cancelUrl }}" class="btn btn-secondary cancel confirm-needed">{{ __('Cancel') }}</a>
            <input class="btn btn-primary" type="submit" value="{{ __('Save') }}">
        </div>
    </div>
</form>
@stop
