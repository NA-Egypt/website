{{-- Opens when "Other" is chosen. --}}
<div class="other-input mt-2 {{ $value === '__other__' ? '' : 'd-none' }}">
    <input type="text" name="{{ $name }}_other" class="form-control form-control-custom" maxlength="255" placeholder="{{ __('messages.Please specify other option...') }}" aria-label="{{ $field->label }}: {{ __('messages.Other') }}" aria-describedby="error_{{ $field->id }}" value="{{ old($name.'_other') }}">
</div>
