<?php

use App\Filament\Server\Widgets\ServerConsole;
use App\Filament\Server\Widgets\ServerCpuChart;
use App\Filament\Server\Widgets\ServerDiskIoChart;
use App\Filament\Server\Widgets\ServerMemoryChart;
use App\Filament\Server\Widgets\ServerNetworkChart;
use App\Filament\Server\Widgets\ServerOverview;
use Livewire\Attributes\On;

// Filament's CanPoll trait defaults $pollingInterval to '5s', so removing the
// override is not the same as disabling polling — it has to be explicitly null.
it('never polls any console widget', function (string $widget) {
    $property = new ReflectionProperty($widget, 'pollingInterval');

    expect($property->getDefaultValue())->toBeNull();
})->with([
    ServerOverview::class,
    ServerCpuChart::class,
    ServerMemoryChart::class,
    ServerNetworkChart::class,
    ServerDiskIoChart::class,
]);

it('does not listen for stats over livewire', function () {
    $listeners = collect((new ReflectionClass(ServerConsole::class))->getMethods())
        ->flatMap(fn (ReflectionMethod $method) => $method->getAttributes(On::class))
        ->flatMap(fn (ReflectionAttribute $attribute) => $attribute->getArguments())
        ->all();

    expect($listeners)->not->toContain('store-stats');
});

// The console pushes chart data by dispatching 'updateChartData' straight to
// Filament's client-side listener; if a Filament upgrade renames it, the charts
// would freeze silently. This fails CI instead.
it('still finds filament listening for updateChartData in the browser', function () {
    $chartJs = file_get_contents(dirname(__DIR__, 3) . '/vendor/filament/widgets/dist/components/chart.js');

    expect($chartJs)->toMatch('/addEventListener\((["\'])updateChartData\1/');
});

// Filament re-runs canView() on the lazy-load request and aborts with a 403 when
// it fails. The charts' canView() depends on the live server status, which can
// change between the page render and that request, so they must mount eagerly.
it('mounts the status-dependent charts with the page', function (string $widget) {
    $property = new ReflectionProperty($widget, 'isLazy');

    expect($property->getValue())->toBeFalse();
})->with([
    ServerCpuChart::class,
    ServerMemoryChart::class,
    ServerNetworkChart::class,
    ServerDiskIoChart::class,
]);
