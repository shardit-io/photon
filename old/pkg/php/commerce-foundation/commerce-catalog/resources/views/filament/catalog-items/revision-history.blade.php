<x-filament-panels::page>
    <div class="space-y-2">
        <div>
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $record->name }}</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $record->sku }} · {{ $record->slug }}</p>
        </div>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
