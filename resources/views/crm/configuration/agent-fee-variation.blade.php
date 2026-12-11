<div class="flex flex-wrap items-center gap-2" data-fee-variation>
    <input class="{{ $input }} min-w-32 flex-1" name="{{ $rowKey }}[name]" maxlength="100" aria-label="Variation name" placeholder="Variation name" value="{{ $variationName }}">
    <input type="number" class="{{ $input }} min-w-28 flex-1" name="{{ $rowKey }}[amount]" min="0" max="999999999.99" step="0.01" aria-label="Variation fee" data-inherited-fee value="{{ $variationAmount }}">
    <button class="font-semibold text-red-700 underline" type="button" data-remove-fee-variation>Remove</button>
</div>
