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
                    {{ __('Modify category') }}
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
                <label for="description" class="col-form-label col-sm-3">
                    {{ __('Description') }}
                </label>
                <div class="col-sm-9">
                    <div class="position-relative">
                        <textarea
                            class="form-control"
                            id="description"
                            name="description"
                            rows="3"
                            style="padding-right: 40px;"
                        >{{ old('description', $category->description ?? '') }}</textarea>
                        <div class="position-absolute" style="top: 8px; right: 8px;">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-info"
                                data-coreui-toggle="tooltip"
                                data-coreui-placement="top"
                                title="{{ __('The description helps AI to better match transactions to this category during document processing.') }}"
                            >
                                <i class="fa fa-info-circle"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <label for="active" class="col-form-label col-sm-3">
                    {{ __('Active') }}
                </label>
                <div class="col-sm-9">
                    <input
                        id="active"
                        class="form-check-input"
                        name="active"
                        type="checkbox"
                        value="1"
                        @if (old())
                            @if (old('active') == '1')
                                checked="checked"
                            @endif
                        @elseif(isset($category))
                            @if ($category['active'] == '1')
                                checked="checked"
                            @endif
                        @else
                            checked="checked"
                        @endif
                    >
                </div>
            </div>

            <div class="row mb-3">
                <label for="parent_id" class="col-form-label col-sm-3">
                    {{ __('Parent category') }}
                </label>
                <div class="col-sm-9">
                    <select
                        class="form-control"
                        id="parent_id"
                        name="parent_id"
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
                </div>
            </div>

            <div class="row mb-3">
                <label for="calculate_budget_suggestions" class="col-form-label col-sm-3">
                    {{ __('Calculate budget suggestions') }}
                </label>
                <div class="col-sm-9">
                    @php
                        $selectedParentId = old() ? old('parent_id') : ($category->parent_id ?? null);
                        $parentSuggestionsOff = $selectedParentId && in_array((int) $selectedParentId, $parentsSuggestionsOff, true);
                        $ownSuggestions = isset($category) ? ($category->calculate_budget_suggestions ? 1 : 0) : 1;
                        $suggestionsOn = old() ? old('calculate_budget_suggestions') == '1' : $ownSuggestions;
                    @endphp
                    <input type="hidden" id="calculate_budget_suggestions_hidden" name="calculate_budget_suggestions" value="{{ $parentSuggestionsOff && $suggestionsOn ? 1 : 0 }}">
                    <input
                        id="calculate_budget_suggestions"
                        class="form-check-input"
                        name="calculate_budget_suggestions"
                        type="checkbox"
                        value="1"
                        @checked($suggestionsOn)
                        @disabled($parentSuggestionsOff)
                    >
                    <div
                        class="form-text"
                        id="calculate_budget_suggestions_help"
                        data-default="{{ __('When off, the budget review skips this category and its subcategories.') }}"
                        data-excluded="{{ __('Excluded via parent category') }}"
                    >
                        @if ($parentSuggestionsOff)
                            {{ __('Excluded via parent category') }}
                        @else
                            {{ __('When off, the budget review skips this category and its subcategories.') }}
                        @endif
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <label for="default_aggregation" class="col-form-label col-sm-3">
                    {{ __('Default aggregation') }}
                </label>
                <div class="col-sm-9">
                    <select
                        class="form-control"
                        id="default_aggregation"
                        name="default_aggregation"
                    >
                        <option value="month" @if (old('default_aggregation') == 'month') selected="selected" @elseif(isset($category) && $category->default_aggregation == 'month') selected="selected" @endif>{{ __('Month') }}</option>
                        <option value="quarter" @if (old('default_aggregation') == 'quarter') selected="selected" @elseif(isset($category) && $category->default_aggregation == 'quarter') selected="selected" @endif>{{ __('Quarter') }}</option>
                        <option value="year" @if (old('default_aggregation') == 'year') selected="selected" @elseif(isset($category) && $category->default_aggregation == 'year') selected="selected" @endif>{{ __('Year') }}</option>
                    </select>
                </div>
            </div>
            @if (auth()->user()->recharge_tags_enabled)
            <div class="row mb-3">
                <label for="tag_requirement" class="col-form-label col-sm-3">
                    {{ __('Tag requirement') }}
                </label>
                <div class="col-sm-9">
                    @php
                        $currentTagRequirement = old('tag_requirement', isset($category) ? $category->tag_requirement->value : 'none');
                    @endphp
                    <select class="form-control" id="tag_requirement" name="tag_requirement">
                        <option value="none" @selected($currentTagRequirement === 'none')>{{ __('No tag required') }}</option>
                        <option value="required" @selected($currentTagRequirement === 'required')>{{ __('Requires a tag') }}</option>
                        <option value="required_nil" @selected($currentTagRequirement === 'required_nil')>{{ __('Requires a tag - expect nil') }}</option>
                    </select>
                </div>
            </div>
            @endif
        </div>
        <div class="card-footer text-end">
            @csrf

            <a href="{{ $cancelUrl }}" class="btn btn-secondary cancel confirm-needed">{{ __('Cancel') }}</a>
            <input class="btn btn-primary" type="submit" value="{{ __('Save') }}">
        </div>
    </div>
</form>
@stop
