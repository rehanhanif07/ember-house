<label class="lo-field">{{ $label }}
    <input type="text" inputmode="decimal" maxlength="8" wire:model.live.debounce.400ms="ops.{{ $key }}" class="cu-input" @error("ops.{$key}") aria-invalid="true" @enderror>
    @error("ops.{$key}") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
</label>
