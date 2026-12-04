<?php

namespace App\Filament\Pages;

use App\Filament\NavigationGroup;
use App\Models\AnalyticsEvent;
use App\Services\Analytics as AnalyticsService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Analytics & Measurement: what shoppers did on the website, read from the analytics_events log.
 * Discovery, cart, checkout and WhatsApp events, the shopping funnel, and the top searches,
 * products, pages and sources. When Google Analytics is connected the same events go there too.
 *
 * Periods are store days in Lomé time: today, the last 7, 30 or 90 days, or one chosen day.
 */
class Analytics extends Page
{
    protected string $view = 'filament.pages.analytics';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?int $navigationSort = 3;

    public const Ranges = [1 => 'Today', 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'];

    /**
     * Event groups shown on the page: event name => label.
     */
    public const Groups = [
        'Discovery' => [
            'page_view' => 'Page views',
            'view_item' => 'Product views',
            'search' => 'Searches',
            'search_no_results' => 'Searches with no results',
            'select_category' => 'Category views',
            'select_currency' => 'Currency changes',
        ],
        'Sales' => [
            'add_to_cart' => 'Added to cart',
            'remove_from_cart' => 'Removed from cart',
            'begin_checkout' => 'Checkouts started',
            'purchase' => 'Orders placed',
            'payment_attempted' => 'Online payments started',
            'payment_successful' => 'Online payments received',
        ],
        'Contact' => [
            'whatsapp_click' => 'WhatsApp clicks',
            'generate_lead' => 'Business quote requests',
        ],
    ];

    /**
     * Browsing sessions that reached each step, in order.
     */
    public const Funnel = [
        'view_item' => 'Viewed a product',
        'add_to_cart' => 'Added to cart',
        'begin_checkout' => 'Started checkout',
        'purchase' => 'Placed an order',
    ];

    public const Timezone = 'Africa/Lome';

    #[Url(except: 30)]
    public int $days = 30;

    /**
     * One store day (Y-m-d); empty uses the range above.
     */
    #[Url(except: '')]
    public string $day = '';

    public static function getNavigationLabel(): string
    {
        return __('Analytics');
    }

    public function getTitle(): string
    {
        return __('Analytics & Measurement');
    }

    public function updatedDays(): void
    {
        $this->days = array_key_exists($this->days, self::Ranges) ? $this->days : 30;
        $this->day = '';
    }

    public function updatedDay(): void
    {
        $this->day = $this->validDay($this->day) ?? '';
    }

    public function showDay(string $day): void
    {
        $this->day = $this->validDay($day) ?? '';
    }

    public function clearDay(): void
    {
        $this->day = '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        [$since, $until] = $this->window();
        $base = fn () => AnalyticsEvent::query()->where('created_at', '>=', $since)->where('created_at', '<', $until);

        $purchases = $this->events('purchase', $since, $until);
        $term = fn (AnalyticsEvent $event) => mb_strtolower(trim((string) ($event->properties['search_term'] ?? '')));

        return [
            'counts' => $base()->selectRaw('name, count(*) as total')->groupBy('name')->pluck('total', 'name'),
            'visitors' => $base()->where('name', 'page_view')->distinct()->count('session_id'),
            'funnel' => collect(self::Funnel)->map(fn (string $label, string $name) => [
                'label' => __($label),
                'sessions' => $base()->where('name', $name)->distinct()->count('session_id'),
            ]),
            'orderValue' => (int) $purchases->sum(fn (AnalyticsEvent $event) => (int) ($event->properties['value'] ?? 0)),
            'fulfilment' => $this->top($purchases, fn (AnalyticsEvent $event) => match ($event->properties['fulfilment'] ?? null) {
                'pickup' => __('In-store pickup'),
                'delivery' => __('Delivery in Togo'),
                'international' => __('International delivery'),
                default => null,
            }),
            'countries' => $this->top($purchases, fn (AnalyticsEvent $event) => $event->properties['country'] ?? null)
                ->mapWithKeys(fn (int $total, string $code) => [(locale_get_display_region('-'.$code, app()->getLocale()) ?: $code) => $total]),
            'topSearches' => $this->top($this->events('search', $since, $until), $term),
            'noResultSearches' => $this->top($this->events('search_no_results', $since, $until), $term),
            'topProducts' => $this->top($this->events('view_item', $since, $until), fn (AnalyticsEvent $event) => $event->properties['items'][0]['item_name'] ?? null),
            'topCartProducts' => $this->top($this->events('add_to_cart', $since, $until), fn (AnalyticsEvent $event) => $event->properties['items'][0]['item_name'] ?? null),
            'topPages' => $this->top($this->events('page_view', $since, $until), 'path'),
            'sources' => $this->top($this->events('page_view', $since, $until), 'referrer'),
            'whatsappPages' => $this->top($this->events('whatsapp_click', $since, $until), 'path'),
            'googleConnected' => AnalyticsService::googleEnabled(),
            'daily' => $this->day !== '' || $this->days === 1 ? collect() : $this->daily($since, $until),
            'periodLabel' => $this->day !== ''
                ? CarbonImmutable::parse($this->day)->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY')
                : __(self::Ranges[$this->days]),
            'today' => CarbonImmutable::now(self::Timezone)->format('Y-m-d'),
        ];
    }

    /**
     * Start (inclusive) and end (exclusive) of the period, in UTC.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(): array
    {
        if ($day = $this->validDay($this->day)) {
            $start = CarbonImmutable::parse($day, self::Timezone)->startOfDay();

            return [$start->utc(), $start->addDay()->utc()];
        }

        $today = CarbonImmutable::now(self::Timezone)->startOfDay();

        return [$today->subDays($this->days - 1)->utc(), $today->addDay()->utc()];
    }

    private function validDay(string $day): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            return null;
        }

        $date = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $day, self::Timezone), null, false);

        return $date && $date->format('Y-m-d') === $day && ! $date->isFuture() ? $day : null;
    }

    /**
     * Visitors, page views, cart additions, orders and order value for each store day, newest first.
     *
     * @return Collection<string, array{visitors: int, page_views: int, add_to_cart: int, whatsapp: int, orders: int, value: int}>
     */
    private function daily(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $rows = [];

        for ($date = $to->setTimezone(self::Timezone)->subDay()->startOfDay(); $date->utc() >= $from; $date = $date->subDay()) {
            $rows[$date->format('Y-m-d')] = ['sessions' => [], 'page_views' => 0, 'add_to_cart' => 0, 'whatsapp' => 0, 'orders' => 0, 'value' => 0];
        }

        AnalyticsEvent::query()
            ->whereIn('name', ['page_view', 'add_to_cart', 'whatsapp_click', 'purchase'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->select(['id', 'name', 'session_id', 'properties', 'created_at'])
            ->lazyById(2000)
            ->each(function (AnalyticsEvent $event) use (&$rows) {
                $key = $event->created_at->copy()->setTimezone(self::Timezone)->format('Y-m-d');

                if (! isset($rows[$key])) {
                    return;
                }

                match ($event->name) {
                    'page_view' => [$rows[$key]['page_views']++, $event->session_id ? $rows[$key]['sessions'][$event->session_id] = true : null],
                    'add_to_cart' => $rows[$key]['add_to_cart']++,
                    'whatsapp_click' => $rows[$key]['whatsapp']++,
                    default => [$rows[$key]['orders']++, $rows[$key]['value'] += (int) ($event->properties['value'] ?? 0)],
                };
            });

        return collect($rows)->map(fn (array $row) => [
            'visitors' => count($row['sessions']),
            'page_views' => $row['page_views'],
            'add_to_cart' => $row['add_to_cart'],
            'whatsapp' => $row['whatsapp'],
            'orders' => $row['orders'],
            'value' => $row['value'],
        ]);
    }

    /**
     * @return Collection<int, AnalyticsEvent>
     */
    private function events(string $name, CarbonImmutable $since, CarbonImmutable $until): Collection
    {
        return AnalyticsEvent::query()
            ->where('name', $name)
            ->where('created_at', '>=', $since)->where('created_at', '<', $until)
            ->latest('id')->limit(5000)->get(['id', 'properties']);
    }

    /**
     * The most common values of one property, as value => count, top 10.
     *
     * @return Collection<string, int>
     */
    private function top(Collection $events, string|callable $key): Collection
    {
        return $events
            ->map(fn (AnalyticsEvent $event) => is_callable($key) ? $key($event) : ($event->properties[$key] ?? null))
            ->filter(fn ($value) => filled($value))
            ->countBy()
            ->sortDesc()
            ->take(10);
    }
}
