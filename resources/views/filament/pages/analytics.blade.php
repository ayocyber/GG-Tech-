@php
    use App\Enums\Market;
    use App\Filament\Pages\Analytics;

    $market = Market::Togo;
    $firstStep = max(1, $funnel->first()['sessions'] ?? 0);
    $peak = max(1, $daily->max('visitors') ?? 0);
    $card = 'border-radius: 0.75rem; padding: 1rem; background: var(--gray-50, #f9fafb); border: 1px solid rgba(0,0,0,.06);';
    $bar = fn (float $share, string $height = '0.5rem') => '<div style="height:'.$height.'; border-radius:999px; background: rgba(0,0,0,.06);" role="presentation"><div style="height:'.$height.'; width:'.round($share).'%; border-radius:999px; background:#d7102b;"></div></div>';
@endphp

<x-filament-panels::page>
    <div style="display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:1rem;">
        <p style="max-width:44rem; font-size:.875rem; opacity:.75;">
            {{ __('What shoppers did on the website: how they found products, how far they got through checkout, and how often they contacted you on WhatsApp. Counts come from the website\'s own event log, so they work even before Google Analytics is connected.') }}
        </p>
        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:.5rem;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="days" aria-label="{{ __('Date range') }}">
                    @foreach (Analytics::Ranges as $value => $label)
                        <option value="{{ $value }}">{{ __($label) }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <span style="font-size:.75rem; opacity:.6;">{{ __('or') }}</span>
            <x-filament::input.wrapper>
                <x-filament::input type="date" wire:model.live="day" max="{{ $today }}" aria-label="{{ __('Pick a day') }}" />
            </x-filament::input.wrapper>
            @if ($day !== '')
                <x-filament::button color="gray" size="sm" wire:click="clearDay">{{ __('Clear day') }}</x-filament::button>
            @endif
        </div>
    </div>

    <p style="font-size:.875rem;">
        {{ __('Showing') }} <strong>{{ $periodLabel }}</strong> <span style="font-size:.75rem; opacity:.6;">({{ __('Lomé time') }})</span>
        @unless ($googleConnected)
            <span style="font-size:.75rem; opacity:.6;"> · {{ __('Google Analytics is not connected yet: add GA_MEASUREMENT_ID to send these events to Google too.') }}</span>
        @endunless
    </p>

    {{-- Headline figures --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(10rem, 1fr)); gap:.75rem;">
        @foreach ([
            [__('Visitors'), number_format($visitors)],
            [__('Page views'), number_format($counts['page_view'] ?? 0)],
            [__('Orders placed'), number_format($counts['purchase'] ?? 0)],
            [__('Order value'), $market->format($orderValue)],
            [__('WhatsApp clicks'), number_format($counts['whatsapp_click'] ?? 0)],
        ] as [$label, $value])
            <div style="{{ $card }}">
                <div style="font-size:.75rem; opacity:.7;">{{ $label }}</div>
                <div style="font-size:1.5rem; font-weight:700; margin-top:.25rem;">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    {{-- Event groups --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(16rem, 1fr)); gap:1rem;">
        @foreach (Analytics::Groups as $group => $events)
            <x-filament::section :heading="__($group)">
                <dl style="display:grid; gap:.5rem;">
                    @foreach ($events as $name => $label)
                        <div style="display:flex; justify-content:space-between; gap:1rem; font-size:.875rem;">
                            <dt style="opacity:.8;">{{ __($label) }}</dt>
                            <dd style="font-weight:700;">{{ number_format($counts[$name] ?? 0) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-filament::section>
        @endforeach
    </div>

    {{-- Day by day --}}
    @if ($daily->isNotEmpty())
        <x-filament::section :heading="__('Day by day')" :description="__('Click a day to see it on its own.')">
            <div style="overflow-x:auto;">
                <table style="width:100%; font-size:.875rem; border-collapse:collapse;">
                    <thead>
                        <tr style="text-align:left; font-size:.7rem; text-transform:uppercase; letter-spacing:.05em; opacity:.6;">
                            <th style="padding:.5rem .75rem .5rem 0;">{{ __('Day') }}</th>
                            <th style="padding:.5rem .75rem;">{{ __('Visitors') }}</th>
                            <th style="padding:.5rem .75rem; text-align:right;">{{ __('Page views') }}</th>
                            <th style="padding:.5rem .75rem; text-align:right;">{{ __('Added to cart') }}</th>
                            <th style="padding:.5rem .75rem; text-align:right;">{{ __('WhatsApp clicks') }}</th>
                            <th style="padding:.5rem .75rem; text-align:right;">{{ __('Orders') }}</th>
                            <th style="padding:.5rem 0 .5rem .75rem; text-align:right;">{{ __('Order value') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daily as $date => $row)
                            <tr wire:key="day-{{ $date }}" wire:click="showDay('{{ $date }}')" style="cursor:pointer; border-top:1px solid rgba(0,0,0,.06);">
                                <td style="padding:.5rem .75rem .5rem 0; white-space:nowrap; font-weight:600;">
                                    {{ \Carbon\CarbonImmutable::parse($date)->locale(app()->getLocale())->isoFormat('ddd D MMM') }}
                                    @if ($date === $today)
                                        <x-filament::badge color="gray" size="sm" style="display:inline-flex; margin-left:.25rem;">{{ __('Today') }}</x-filament::badge>
                                    @endif
                                </td>
                                <td style="padding:.5rem .75rem;">
                                    <div style="display:flex; align-items:center; gap:.5rem;">
                                        <div style="width:6rem;">{!! $bar($row['visitors'] / $peak * 100) !!}</div>
                                        <strong>{{ number_format($row['visitors']) }}</strong>
                                    </div>
                                </td>
                                <td style="padding:.5rem .75rem; text-align:right;">{{ number_format($row['page_views']) }}</td>
                                <td style="padding:.5rem .75rem; text-align:right;">{{ number_format($row['add_to_cart']) }}</td>
                                <td style="padding:.5rem .75rem; text-align:right;">{{ number_format($row['whatsapp']) }}</td>
                                <td style="padding:.5rem .75rem; text-align:right; font-weight:700;">{{ number_format($row['orders']) }}</td>
                                <td style="padding:.5rem 0 .5rem .75rem; text-align:right;">{{ $market->format($row['value']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    {{-- Funnel --}}
    <x-filament::section :heading="__('Shopping funnel')" :description="__('Browsing sessions that reached each step.')">
        <ol style="display:grid; gap:.75rem;">
            @foreach ($funnel as $step)
                @php($share = round($step['sessions'] / $firstStep * 100))
                <li>
                    <div style="display:flex; justify-content:space-between; font-size:.875rem; margin-bottom:.35rem;">
                        <span style="font-weight:600;">{{ $loop->iteration }}. {{ $step['label'] }}</span>
                        <span><strong>{{ number_format($step['sessions']) }}</strong> <span style="opacity:.6;">· {{ $share }}%</span></span>
                    </div>
                    {!! $bar($share, '0.625rem') !!}
                </li>
            @endforeach
        </ol>
    </x-filament::section>

    {{-- Top lists --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(18rem, 1fr)); gap:1rem;">
        @foreach ([
            [__('Top searches'), $topSearches, __('No searches yet.'), null],
            [__('Searches with no results'), $noResultSearches, __('Every search found something.'), __('Ideas for new stock, or words to add to product names.')],
            [__('Most viewed products'), $topProducts, __('No product views yet.'), null],
            [__('Most added to cart'), $topCartProducts, __('Nothing added to a cart yet.'), null],
            [__('Most visited pages'), $topPages, __('No page views yet.'), null],
            [__('Where visitors come from'), $sources, __('No visits from other websites yet.'), __('Visits from Google, Facebook, WhatsApp and other websites. Direct visits are not listed.')],
            [__('Pages where WhatsApp was clicked'), $whatsappPages, __('No WhatsApp clicks yet.'), null],
            [__('Orders by delivery method'), $fulfilment, __('No orders yet.'), null],
            [__('Orders by country'), $countries, __('No orders yet.'), null],
        ] as [$title, $rows, $empty, $hint])
            <x-filament::section :heading="$title" compact>
                @if ($rows->isEmpty())
                    <p style="font-size:.8rem; opacity:.6;">{{ $empty }}</p>
                @else
                    <ol style="display:grid; grid-template-columns:minmax(0, 1fr);">
                        @foreach ($rows as $value => $total)
                            <li style="display:flex; justify-content:space-between; gap:.75rem; padding:.4rem 0; font-size:.875rem; {{ $loop->first ? '' : 'border-top:1px solid rgba(0,0,0,.06);' }}">
                                <span style="flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="{{ $value }}">{{ $value }}</span>
                                <strong style="flex-shrink:0;">{{ number_format($total) }}</strong>
                            </li>
                        @endforeach
                    </ol>
                @endif
                @if ($hint && $rows->isNotEmpty())
                    <p style="margin-top:.5rem; font-size:.7rem; opacity:.6;">{{ $hint }}</p>
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
