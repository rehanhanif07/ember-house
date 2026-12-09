<div x-data="{ copied: false }" style="display: flex; flex-direction: column; align-items: center; gap: 14px;">
    <div style="padding: 12px; border-radius: 16px; background: #FFFFFF; border: 1px solid #EADFCF;" aria-label="QR code of the link">{!! $qr !!}</div>
    <div style="display: flex; gap: 8px; width: 100%;">
        <input type="text" readonly value="{{ $url }}" aria-label="Phone link" class="cu-input" style="flex: 1; font-size: 13px;" onclick="this.select()">
        <button type="button" class="cu-btn" x-on:click="navigator.clipboard.writeText(@js($url)); copied = true; setTimeout(() => copied = false, 2000)" x-text="copied ? 'Copied' : 'Copy'"></button>
    </div>
</div>
