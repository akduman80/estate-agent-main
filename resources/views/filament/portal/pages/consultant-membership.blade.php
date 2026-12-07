<x-filament-panels::page>
    @php($business = $this->getBusiness())
    <x-filament::section>
        @if($business)
            <p class="text-sm text-gray-500">Bağlı olduğunuz emlak işletmesi</p>
            <p class="mt-1 text-lg font-bold" data-consultant-business>{{ $business->businessDisplayName() }}</p>
            <p class="mt-3 text-sm text-gray-500">İşletme adına girdiğiniz ilanların sahibi işletmedir. İşletmeden ayrılırsanız bu ilanlar işletmede kalır.</p>
        @else
            <p class="text-sm text-gray-500">Şu an bir işletmeye bağlı değilsiniz.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
