<button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $label }}" wire:click="toggle('{{ $key }}')" class="lo-switch"><span></span></button>
