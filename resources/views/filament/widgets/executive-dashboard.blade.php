@php
    $s = $snapshot;
@endphp

<x-filament-widgets::widget>
    @assets
        <script src="{{ asset('vendor/echarts/echarts.min.js') }}"></script>
    @endassets

    <div wire:poll.30s="refreshSnapshot"></div>

    <div class="xd" wire:ignore>
        <style>
            .xd { --xd-ink: #0f172a; --xd-muted: #64748b; --xd-card: rgba(255,255,255,.82); --xd-line: rgba(99,102,241,.16);
                  --xd-good: #10b981; --xd-warn: #f59e0b; --xd-bad: #ef4444; --xd-info: #6366f1; --xd-muted-tone: #94a3b8;
                  display: grid; gap: 1rem; }
            .dark .xd { --xd-ink: #f1f5f9; --xd-muted: #94a3b8; --xd-card: rgba(15,23,42,.72); --xd-line: rgba(129,140,248,.24); }

            .xd-hero { position: relative; overflow: hidden; border-radius: 1.25rem; padding: 1.5rem 1.75rem; color: #fff;
                       background: linear-gradient(120deg, #4f46e5 0%, #7c3aed 48%, #0ea5e9 100%);
                       box-shadow: 0 18px 44px -18px rgba(79,70,229,.7); display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
            .xd-hero::before, .xd-hero::after { content: ''; position: absolute; border-radius: 999px; filter: blur(2px); opacity: .22; background: #fff; }
            .xd-hero::before { width: 16rem; height: 16rem; inset-inline-end: -4rem; inset-block-start: -8rem; animation: xd-float 9s ease-in-out infinite; }
            .xd-hero::after { width: 9rem; height: 9rem; inset-inline-start: 22%; inset-block-end: -5rem; animation: xd-float 11s ease-in-out infinite reverse; }
            .xd-hero h2 { font-size: 1.5rem; font-weight: 800; margin: 0; position: relative; }
            .xd-hero p { margin: .25rem 0 0; opacity: .9; position: relative; }
            .xd-clock { position: relative; text-align: end; }
            .xd-clock strong { display: block; font-size: 2rem; font-weight: 800; letter-spacing: .02em; font-variant-numeric: tabular-nums; }
            .xd-live { display: inline-flex; align-items: center; gap: .4rem; font-size: .8rem; background: rgba(255,255,255,.18); border-radius: 999px; padding: .2rem .7rem; }
            .xd-live i { width: .55rem; height: .55rem; border-radius: 999px; background: #34d399; box-shadow: 0 0 0 0 rgba(52,211,153,.7); animation: xd-pulse 1.8s infinite; }

            .xd-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(13.5rem, 1fr)); }
            .xd-kpi, .xd-card { position: relative; overflow: hidden; border-radius: 1.1rem; background: var(--xd-card); border: 1px solid var(--xd-line);
                                box-shadow: 0 1px 2px rgba(15,23,42,.05), 0 12px 30px -14px rgba(79,70,229,.28);
                                -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px);
                                animation: xd-rise .7s cubic-bezier(.2,.8,.2,1) both; }
            .xd-kpi { padding: 1rem 1.1rem .5rem; transition: transform .2s ease, box-shadow .2s ease; }
            .xd-kpi:hover { transform: translateY(-3px); box-shadow: 0 2px 4px rgba(15,23,42,.06), 0 20px 40px -14px rgba(79,70,229,.45); }
            .xd-kpi::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 0; height: 3px; background: var(--xd-tone, var(--xd-info)); }
            .xd-tone-good { --xd-tone: var(--xd-good); } .xd-tone-warn { --xd-tone: var(--xd-warn); }
            .xd-tone-bad { --xd-tone: var(--xd-bad); } .xd-tone-info { --xd-tone: var(--xd-info); } .xd-tone-muted { --xd-tone: var(--xd-muted-tone); }
            .xd-kpi-label { font-size: .85rem; color: var(--xd-muted); font-weight: 600; }
            .xd-kpi-value { margin-top: .25rem; font-size: 1.75rem; font-weight: 800; color: var(--xd-ink); font-variant-numeric: tabular-nums; line-height: 1.25; }
            .xd-kpi-value small { font-size: .8rem; font-weight: 600; color: var(--xd-muted); margin-inline-start: .3rem; }
            .xd-kpi-hint { font-size: .8rem; color: var(--xd-tone, var(--xd-muted)); margin-top: .1rem; font-weight: 600; }
            .xd-spark { height: 2.6rem; margin: .35rem -.4rem 0; }

            .xd-grid { display: grid; gap: 1rem; grid-template-columns: repeat(12, minmax(0, 1fr)); }
            .xd-card { padding: 1rem 1.1rem; }
            .xd-card h3 { margin: 0 0 .25rem; font-size: .95rem; font-weight: 800; color: var(--xd-ink); }
            .xd-card .xd-sub { font-size: .78rem; color: var(--xd-muted); }
            .xd-chart { height: 17rem; }
            .xd-span-4 { grid-column: span 4; } .xd-span-5 { grid-column: span 5; } .xd-span-7 { grid-column: span 7; } .xd-span-8 { grid-column: span 8; }
            @media (max-width: 1024px) { .xd-span-4, .xd-span-5, .xd-span-7, .xd-span-8 { grid-column: span 12; } }

            @keyframes xd-rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
            @keyframes xd-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(14px); } }
            @keyframes xd-pulse { 70% { box-shadow: 0 0 0 .6rem rgba(52,211,153,0); } 100% { box-shadow: 0 0 0 0 rgba(52,211,153,0); } }
            @media (prefers-reduced-motion: reduce) {
                .xd-hero::before, .xd-hero::after, .xd-live i, .xd-kpi, .xd-card { animation: none !important; }
                .xd-kpi:hover { transform: none; }
            }
        </style>

        <section class="xd-hero">
            <div>
                <h2 data-role="greeting">{{ $s['greeting'] ?? '' }}</h2>
                <p><span data-role="today">{{ $s['today'] ?? '' }}</span> · نمای زندهٔ وضعیت مجموعه</p>
            </div>
            <div class="xd-clock">
                <strong data-role="clock">--:--:--</strong>
                <span class="xd-live"><i></i> زنده · به‌روزرسانی هر ۳۰ ثانیه</span>
            </div>
        </section>

        @if (! empty($s['kpis']))
            <div class="xd-kpis">
                @foreach ($s['kpis'] as $index => $kpi)
                    <div class="xd-kpi xd-tone-{{ $kpi['tone'] }}" style="animation-delay: {{ $index * 70 }}ms"
                         data-kpi="{{ $kpi['key'] }}" data-format="{{ $kpi['format'] }}" data-value="{{ $kpi['value'] }}">
                        <div class="xd-kpi-label">{{ $kpi['label'] }}</div>
                        <div class="xd-kpi-value">
                            <span data-role="value">{{ \Illuminate\Support\Number::toPersian(number_format($kpi['value'])) }}{{ $kpi['format'] === 'percent' ? '٪' : '' }}</span>@if (! empty($kpi['suffix']))<small>{{ $kpi['suffix'] }}</small>@endif
                        </div>
                        <div class="xd-kpi-hint" data-role="hint">{{ $kpi['hint'] }}</div>
                        @if (! empty($kpi['spark']))
                            <div class="xd-spark" data-role="spark"></div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        <div class="xd-grid">
            @if (! empty($s['revenue']))
                <div class="xd-card xd-span-8" style="animation-delay: 200ms">
                    <h3>روند درآمد اقامتی</h3>
                    <div class="xd-sub">۱۴ روز اخیر، بر پایهٔ رزروهای تسویه‌شده</div>
                    <div class="xd-chart" data-chart="revenue"></div>
                </div>
            @endif
            @if (! empty($s['occupancy']))
                <div class="xd-card xd-span-4" style="animation-delay: 260ms">
                    <h3>اشغال امروز</h3>
                    <div class="xd-sub">سهم واحدهای پر از واحدهای قابل فروش</div>
                    <div class="xd-chart" data-chart="occupancy"></div>
                </div>
            @endif
            @if (! empty($s['bookings']))
                <div class="xd-card xd-span-5" style="animation-delay: 320ms">
                    <h3>وضعیت رزروها</h3>
                    <div class="xd-sub">سهم هر وضعیت از همهٔ رزروها</div>
                    <div class="xd-chart" data-chart="bookings"></div>
                </div>
            @endif
            @if (! empty($s['pipeline']))
                <div class="xd-card xd-span-7" style="animation-delay: 380ms">
                    <h3>پایپ‌لاین فروش به تفکیک مرحله</h3>
                    <div class="xd-sub">ارزش معاملات باز در هر مرحله (تومان)</div>
                    <div class="xd-chart" data-chart="pipeline"></div>
                </div>
            @endif
        </div>
    </div>

    @script
        <script>
            const root = $wire.$el.querySelector('.xd');
            const fmt = new Intl.NumberFormat('fa-IR');
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const font = 'Vazirmatn, Tahoma, sans-serif';
            const charts = {};
            let snapshot = $wire.snapshot ?? {};

            const dark = () => document.documentElement.classList.contains('dark');
            const colors = () => ({
                text: dark() ? '#cbd5e1' : '#475569',
                muted: dark() ? '#94a3b8' : '#64748b',
                grid: dark() ? 'rgba(148,163,184,.16)' : 'rgba(100,116,139,.16)',
                primary: '#6366f1', violet: '#8b5cf6', cyan: '#22d3ee',
            });

            const compact = (value) => {
                if (value >= 1e9) { return fmt.format(+(value / 1e9).toFixed(1)) + ' میلیارد'; }
                if (value >= 1e6) { return fmt.format(+(value / 1e6).toFixed(1)) + ' میلیون'; }
                if (value >= 1e3) { return fmt.format(+(value / 1e3).toFixed(1)) + ' هزار'; }
                return fmt.format(value);
            };

            const chartAt = (key, element) => {
                if (! element || ! window.echarts) { return null; }
                charts[key] ??= window.echarts.init(element, null, { renderer: 'canvas' });
                return charts[key];
            };

            const toneColor = (tone) => ({ good: '#10b981', warn: '#f59e0b', bad: '#ef4444', info: '#6366f1', muted: '#94a3b8' }[tone] ?? '#6366f1');

            const countUp = (element, to, format) => {
                const from = Number(element.dataset.shown ?? 0);
                const show = (value) => {
                    element.textContent = fmt.format(Math.round(value)) + (format === 'percent' ? '٪' : '');
                    element.dataset.shown = String(value);
                };

                if (reduced || from === to) { show(to); return; }

                const start = performance.now();
                const duration = 1300;
                const step = (now) => {
                    const t = Math.min(1, (now - start) / duration);
                    show(from + (to - from) * (1 - Math.pow(1 - t, 3)));
                    if (t < 1) { requestAnimationFrame(step); }
                };
                requestAnimationFrame(step);
            };

            const renderKpis = () => {
                (snapshot.kpis ?? []).forEach((kpi) => {
                    const card = root.querySelector(`[data-kpi="${kpi.key}"]`);
                    if (! card) { return; }

                    countUp(card.querySelector('[data-role="value"]'), Number(kpi.value), kpi.format);
                    card.querySelector('[data-role="hint"]').textContent = kpi.hint;

                    const spark = card.querySelector('[data-role="spark"]');
                    const chart = spark && kpi.spark ? chartAt('spark-' + kpi.key, spark) : null;
                    if (chart) {
                        const c = toneColor(kpi.tone);
                        chart.setOption({
                            animationDuration: 1500,
                            grid: { left: 0, right: 0, top: 4, bottom: 2 },
                            xAxis: { type: 'category', show: false, inverse: true, boundaryGap: false, data: kpi.spark.map((_, i) => i) },
                            yAxis: { type: 'value', show: false, min: 'dataMin' },
                            series: [{ type: 'line', smooth: true, showSymbol: false, data: kpi.spark, lineStyle: { width: 2.5, color: c },
                                areaStyle: { color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1, colorStops: [{ offset: 0, color: c + '55' }, { offset: 1, color: c + '00' }] } } }],
                        });
                    }
                });
            };

            const renderCharts = () => {
                const c = colors();
                const base = { textStyle: { fontFamily: font, color: c.text }, animationDuration: 1600, animationEasing: 'cubicOut' };

                const revenue = snapshot.revenue ? chartAt('revenue', root.querySelector('[data-chart="revenue"]')) : null;
                if (revenue) {
                    revenue.setOption({
                        ...base,
                        grid: { left: 10, right: 64, top: 26, bottom: 28 },
                        tooltip: { trigger: 'axis', textStyle: { fontFamily: font }, formatter: (p) => `${p[0].axisValue}<br/><b>${fmt.format(p[0].value)}</b> تومان` },
                        xAxis: { type: 'category', inverse: true, boundaryGap: false, data: snapshot.revenue.labels, axisLine: { show: false }, axisTick: { show: false }, axisLabel: { color: c.muted, fontFamily: font } },
                        yAxis: { type: 'value', position: 'right', splitLine: { lineStyle: { color: c.grid } }, axisLabel: { color: c.muted, fontFamily: font, formatter: compact } },
                        series: [{ type: 'line', smooth: true, symbolSize: 9, showSymbol: false, data: snapshot.revenue.values,
                            lineStyle: { width: 3.5, color: { type: 'linear', x: 0, y: 0, x2: 1, y2: 0, colorStops: [{ offset: 0, color: c.cyan }, { offset: 1, color: c.violet }] } },
                            itemStyle: { color: c.primary },
                            areaStyle: { color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1, colorStops: [{ offset: 0, color: 'rgba(99,102,241,.42)' }, { offset: 1, color: 'rgba(99,102,241,0)' }] } } }],
                    });
                }

                const occupancy = snapshot.occupancy ? chartAt('occupancy', root.querySelector('[data-chart="occupancy"]')) : null;
                if (occupancy) {
                    occupancy.setOption({
                        ...base,
                        series: [{ type: 'gauge', startAngle: 210, endAngle: -30, min: 0, max: 100, radius: '92%', center: ['50%', '56%'],
                            progress: { show: true, width: 18, roundCap: true, itemStyle: { color: { type: 'linear', x: 0, y: 0, x2: 1, y2: 1, colorStops: [{ offset: 0, color: c.cyan }, { offset: 1, color: c.primary }] } } },
                            axisLine: { roundCap: true, lineStyle: { width: 18, color: [[1, c.grid]] } },
                            pointer: { show: false }, axisTick: { show: false }, splitLine: { show: false }, axisLabel: { show: false }, anchor: { show: false },
                            title: { offsetCenter: [0, '46%'], color: c.muted, fontSize: 13, fontFamily: font },
                            detail: { valueAnimation: true, offsetCenter: [0, '4%'], fontSize: 38, fontWeight: 800, fontFamily: font, color: c.text, formatter: (v) => fmt.format(Math.round(v)) + '٪' },
                            data: [{ value: snapshot.occupancy.percent, name: `${fmt.format(snapshot.occupancy.occupied)} از ${fmt.format(snapshot.occupancy.sellable)} واحد` }] }],
                    });
                }

                const bookings = snapshot.bookings ? chartAt('bookings', root.querySelector('[data-chart="bookings"]')) : null;
                if (bookings) {
                    bookings.setOption({
                        ...base,
                        tooltip: { trigger: 'item', textStyle: { fontFamily: font }, formatter: (p) => `${p.name}<br/><b>${fmt.format(p.value)}</b> رزرو (${fmt.format(Math.round(p.percent))}٪)` },
                        legend: { bottom: 0, itemWidth: 12, itemHeight: 12, icon: 'circle', textStyle: { color: c.muted, fontFamily: font } },
                        title: { text: fmt.format(snapshot.bookings.total), subtext: 'رزرو', left: 'center', top: '36%', textStyle: { fontSize: 30, fontWeight: 800, color: c.text, fontFamily: font }, subtextStyle: { color: c.muted, fontFamily: font } },
                        series: [{ type: 'pie', radius: ['56%', '78%'], center: ['50%', '46%'], padAngle: 3, avoidLabelOverlap: true, label: { show: false },
                            itemStyle: { borderRadius: 9 }, emphasis: { scaleSize: 7 },
                            data: snapshot.bookings.items.map((i) => ({ name: i.name, value: i.value, itemStyle: { color: i.color } })),
                            animationType: 'expansion' }],
                    });
                }

                const pipeline = snapshot.pipeline ? chartAt('pipeline', root.querySelector('[data-chart="pipeline"]')) : null;
                if (pipeline) {
                    const palette = [c.cyan, c.primary, c.violet, '#ec4899'];
                    pipeline.setOption({
                        ...base,
                        grid: { left: 24, right: 110, top: 8, bottom: 8 },
                        tooltip: { trigger: 'axis', axisPointer: { type: 'none' }, textStyle: { fontFamily: font }, formatter: (p) => `${p[0].name}<br/><b>${fmt.format(p[0].value)}</b> تومان · ${fmt.format(snapshot.pipeline.items[p[0].dataIndex].count)} معامله` },
                        xAxis: { type: 'value', inverse: true, splitLine: { lineStyle: { color: c.grid } }, axisLabel: { show: false } },
                        yAxis: { type: 'category', position: 'right', inverse: true, axisLine: { show: false }, axisTick: { show: false }, axisLabel: { color: c.text, fontFamily: font, fontSize: 13 }, data: snapshot.pipeline.items.map((i) => i.name) },
                        series: [{ type: 'bar', barWidth: 20, data: snapshot.pipeline.items.map((i, n) => ({ value: i.value, itemStyle: { color: palette[n % palette.length], borderRadius: 10 } })),
                            label: { show: true, position: 'left', color: c.text, fontFamily: font, formatter: (p) => compact(p.value) },
                            showBackground: true, backgroundStyle: { color: c.grid, borderRadius: 10 } }],
                    });
                }
            };

            const render = () => { renderKpis(); renderCharts(); };

            const clock = root.querySelector('[data-role="clock"]');
            const tick = () => { clock.textContent = new Date().toLocaleTimeString('fa-IR', { hour12: false }); };
            tick();
            setInterval(tick, 1000);

            const update = (next) => {
                if (! next) { return; }
                snapshot = next;
                root.querySelector('[data-role="greeting"]').textContent = next.greeting ?? '';
                root.querySelector('[data-role="today"]').textContent = next.today ?? '';
                render();
            };

            const listen = $wire.$on ?? $wire.on;
            listen.call($wire, 'executive-dashboard-updated', (event) => update(event?.snapshot ?? event?.[0]?.snapshot));

            // Light/dark switch: rebuild every chart in the new colours.
            new MutationObserver(() => {
                Object.values(charts).forEach((chart) => chart.dispose());
                Object.keys(charts).forEach((key) => delete charts[key]);
                render();
            }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

            new ResizeObserver(() => Object.values(charts).forEach((chart) => chart.resize())).observe(root);

            render();
        </script>
    @endscript
</x-filament-widgets::widget>
