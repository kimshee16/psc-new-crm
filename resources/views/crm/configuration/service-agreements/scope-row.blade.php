<div data-row class="flex items-center gap-2">
    <input type="checkbox" name="scope[{{ $index }}][included]" value="1" aria-label="Included by default" @checked($row['included'] ?? false)>
    <input required maxlength="500" name="scope[{{ $index }}][text]" aria-label="Service line" value="{{ $row['text'] ?? '' }}" class="{{ $input }}">
    <button data-remove-row type="button" class="px-1 text-sm font-semibold text-[#1f7890] underline" aria-label="Remove service line">Remove</button>
</div>
