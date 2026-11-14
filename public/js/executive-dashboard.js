/*
 * داشبورد مدیریتی زنده (ECharts). یک اسکریپت ساده و مستقل از Livewire:
 * هر عنصر .xd روی صفحه را پیدا می‌کند (حتی اگر بعداً با بارگذاری تنبل اضافه شود)،
 * ECharts را فقط در صورت نیاز از همین سایت می‌گیرد و هر خطا را روی خود صفحه نشان می‌دهد.
 */
(function () {
    'use strict';

    if (window.__xdLoader) {
        return;
    }
    window.__xdLoader = true;

    var echartsSrc = (document.currentScript && document.currentScript.dataset.echarts) || '/vendor/echarts/echarts.min.js';
    var fmt = new Intl.NumberFormat('fa-IR');
    var font = 'Vazirmatn, Tahoma, sans-serif';
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function loadEcharts() {
        if (window.echarts) {
            return Promise.resolve();
        }

        if (!window.__xdEchartsPromise) {
            window.__xdEchartsPromise = new Promise(function (resolve, reject) {
                var script = document.createElement('script');
                script.src = echartsSrc;
                script.onload = resolve;
                script.onerror = function () { reject(new Error('فایل نمودارها بارگذاری نشد: ' + echartsSrc)); };
                document.head.appendChild(script);
            });
        }

        return window.__xdEchartsPromise;
    }

    function showError(root, error) {
        var box = root.querySelector('[data-role="error"]');

        if (box) {
            box.hidden = false;
            box.textContent = 'نمایش نمودارها با خطا روبه‌رو شد: ' + (error && error.message ? error.message : error);
        }

        if (window.console) {
            console.error('[executive-dashboard]', error);
        }
    }

    function compact(value) {
        if (value >= 1e9) { return fmt.format(+(value / 1e9).toFixed(1)) + ' میلیارد'; }
        if (value >= 1e6) { return fmt.format(+(value / 1e6).toFixed(1)) + ' میلیون'; }
        if (value >= 1e3) { return fmt.format(+(value / 1e3).toFixed(1)) + ' هزار'; }
        return fmt.format(value);
    }

    function toneColor(tone) {
        return { good: '#10b981', warn: '#f59e0b', bad: '#ef4444', info: '#6366f1', muted: '#94a3b8' }[tone] || '#6366f1';
    }

    function isDark() {
        return document.documentElement.classList.contains('dark');
    }

    function colors() {
        return {
            text: isDark() ? '#cbd5e1' : '#475569',
            muted: isDark() ? '#94a3b8' : '#64748b',
            grid: isDark() ? 'rgba(148,163,184,.16)' : 'rgba(100,116,139,.16)',
            primary: '#6366f1',
            violet: '#8b5cf6',
            cyan: '#22d3ee'
        };
    }

    function Dashboard(root) {
        var self = this;
        var charts = {};
        var snapshot = JSON.parse(root.dataset.snapshot || '{}');

        function chartAt(key, element) {
            if (!element || !window.echarts) { return null; }
            if (!charts[key]) { charts[key] = window.echarts.init(element, null, { renderer: 'canvas' }); }
            return charts[key];
        }

        function countUp(element, to, format) {
            var from = Number(element.dataset.shown || 0);

            function show(value) {
                element.textContent = fmt.format(Math.round(value)) + (format === 'percent' ? '٪' : '');
                element.dataset.shown = String(value);
            }

            if (reduced || from === to) { show(to); return; }

            var start = performance.now();
            var duration = 1300;

            function step(now) {
                var t = Math.min(1, (now - start) / duration);
                show(from + (to - from) * (1 - Math.pow(1 - t, 3)));
                if (t < 1) { requestAnimationFrame(step); }
            }

            requestAnimationFrame(step);
        }

        function renderKpis() {
            (snapshot.kpis || []).forEach(function (kpi) {
                var card = root.querySelector('[data-kpi="' + kpi.key + '"]');
                if (!card) { return; }

                countUp(card.querySelector('[data-role="value"]'), Number(kpi.value), kpi.format);
                card.querySelector('[data-role="hint"]').textContent = kpi.hint;

                var spark = card.querySelector('[data-role="spark"]');
                var chart = spark && kpi.spark ? chartAt('spark-' + kpi.key, spark) : null;

                if (chart) {
                    var c = toneColor(kpi.tone);
                    chart.setOption({
                        animationDuration: 1500,
                        grid: { left: 0, right: 0, top: 4, bottom: 2 },
                        xAxis: { type: 'category', show: false, inverse: true, boundaryGap: false, data: kpi.spark.map(function (_, i) { return i; }) },
                        yAxis: { type: 'value', show: false, min: 'dataMin' },
                        series: [{
                            type: 'line', smooth: true, showSymbol: false, data: kpi.spark,
                            lineStyle: { width: 2.5, color: c },
                            areaStyle: { color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1, colorStops: [{ offset: 0, color: c + '55' }, { offset: 1, color: c + '00' }] } }
                        }]
                    });
                }
            });
        }

        function renderCharts() {
            var c = colors();
            var base = { textStyle: { fontFamily: font, color: c.text }, animationDuration: 1600, animationEasing: 'cubicOut' };
            var chart;

            chart = snapshot.revenue ? chartAt('revenue', root.querySelector('[data-chart="revenue"]')) : null;
            if (chart) {
                chart.setOption(Object.assign({}, base, {
                    grid: { left: 10, right: 64, top: 26, bottom: 28 },
                    tooltip: { trigger: 'axis', textStyle: { fontFamily: font }, formatter: function (p) { return p[0].axisValue + '<br/><b>' + fmt.format(p[0].value) + '</b> تومان'; } },
                    xAxis: { type: 'category', inverse: true, boundaryGap: false, data: snapshot.revenue.labels, axisLine: { show: false }, axisTick: { show: false }, axisLabel: { color: c.muted, fontFamily: font } },
                    yAxis: { type: 'value', position: 'right', splitLine: { lineStyle: { color: c.grid } }, axisLabel: { color: c.muted, fontFamily: font, formatter: compact } },
                    series: [{
                        type: 'line', smooth: true, symbolSize: 9, showSymbol: false, data: snapshot.revenue.values,
                        lineStyle: { width: 3.5, color: { type: 'linear', x: 0, y: 0, x2: 1, y2: 0, colorStops: [{ offset: 0, color: c.cyan }, { offset: 1, color: c.violet }] } },
                        itemStyle: { color: c.primary },
                        areaStyle: { color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1, colorStops: [{ offset: 0, color: 'rgba(99,102,241,.42)' }, { offset: 1, color: 'rgba(99,102,241,0)' }] } }
                    }]
                }));
            }

            chart = snapshot.occupancy ? chartAt('occupancy', root.querySelector('[data-chart="occupancy"]')) : null;
            if (chart) {
                chart.setOption(Object.assign({}, base, {
                    series: [{
                        type: 'gauge', startAngle: 210, endAngle: -30, min: 0, max: 100, radius: '92%', center: ['50%', '56%'],
                        progress: { show: true, width: 18, roundCap: true, itemStyle: { color: { type: 'linear', x: 0, y: 0, x2: 1, y2: 1, colorStops: [{ offset: 0, color: c.cyan }, { offset: 1, color: c.primary }] } } },
                        axisLine: { roundCap: true, lineStyle: { width: 18, color: [[1, c.grid]] } },
                        pointer: { show: false }, axisTick: { show: false }, splitLine: { show: false }, axisLabel: { show: false }, anchor: { show: false },
                        title: { offsetCenter: [0, '46%'], color: c.muted, fontSize: 13, fontFamily: font },
                        detail: { valueAnimation: true, offsetCenter: [0, '4%'], fontSize: 38, fontWeight: 800, fontFamily: font, color: c.text, formatter: function (v) { return fmt.format(Math.round(v)) + '٪'; } },
                        data: [{ value: snapshot.occupancy.percent, name: fmt.format(snapshot.occupancy.occupied) + ' از ' + fmt.format(snapshot.occupancy.sellable) + ' واحد' }]
                    }]
                }));
            }

            chart = snapshot.bookings ? chartAt('bookings', root.querySelector('[data-chart="bookings"]')) : null;
            if (chart) {
                chart.setOption(Object.assign({}, base, {
                    tooltip: { trigger: 'item', textStyle: { fontFamily: font }, formatter: function (p) { return p.name + '<br/><b>' + fmt.format(p.value) + '</b> رزرو (' + fmt.format(Math.round(p.percent)) + '٪)'; } },
                    legend: { bottom: 0, itemWidth: 12, itemHeight: 12, icon: 'circle', textStyle: { color: c.muted, fontFamily: font } },
                    title: { text: fmt.format(snapshot.bookings.total), subtext: 'رزرو', left: 'center', top: '36%', textStyle: { fontSize: 30, fontWeight: 800, color: c.text, fontFamily: font }, subtextStyle: { color: c.muted, fontFamily: font } },
                    series: [{
                        type: 'pie', radius: ['56%', '78%'], center: ['50%', '46%'], padAngle: 3, avoidLabelOverlap: true, label: { show: false },
                        itemStyle: { borderRadius: 9 }, emphasis: { scaleSize: 7 },
                        data: snapshot.bookings.items.map(function (i) { return { name: i.name, value: i.value, itemStyle: { color: i.color } }; }),
                        animationType: 'expansion'
                    }]
                }));
            }

            chart = snapshot.pipeline ? chartAt('pipeline', root.querySelector('[data-chart="pipeline"]')) : null;
            if (chart) {
                var palette = [c.cyan, c.primary, c.violet, '#ec4899'];
                chart.setOption(Object.assign({}, base, {
                    grid: { left: 24, right: 110, top: 8, bottom: 8 },
                    tooltip: { trigger: 'axis', axisPointer: { type: 'none' }, textStyle: { fontFamily: font }, formatter: function (p) { return p[0].name + '<br/><b>' + fmt.format(p[0].value) + '</b> تومان · ' + fmt.format(snapshot.pipeline.items[p[0].dataIndex].count) + ' معامله'; } },
                    xAxis: { type: 'value', inverse: true, splitLine: { lineStyle: { color: c.grid } }, axisLabel: { show: false } },
                    yAxis: { type: 'category', position: 'right', inverse: true, axisLine: { show: false }, axisTick: { show: false }, axisLabel: { color: c.text, fontFamily: font, fontSize: 13 }, data: snapshot.pipeline.items.map(function (i) { return i.name; }) },
                    series: [{
                        type: 'bar', barWidth: 20,
                        data: snapshot.pipeline.items.map(function (i, n) { return { value: i.value, itemStyle: { color: palette[n % palette.length], borderRadius: 10 } }; }),
                        label: { show: true, position: 'left', color: c.text, fontFamily: font, formatter: function (p) { return compact(p.value); } },
                        showBackground: true, backgroundStyle: { color: c.grid, borderRadius: 10 }
                    }]
                }));
            }
        }

        function render() {
            renderKpis();
            renderCharts();
        }

        self.update = function (next) {
            if (!next) { return; }
            snapshot = next;
            root.querySelector('[data-role="greeting"]').textContent = next.greeting || '';
            root.querySelector('[data-role="today"]').textContent = next.today || '';
            render();
        };

        // The clock works even if the charts cannot start.
        var clock = root.querySelector('[data-role="clock"]');
        function tick() { clock.textContent = new Date().toLocaleTimeString('fa-IR', { hour12: false }); }
        tick();
        var timer = setInterval(function () {
            if (!root.isConnected) { clearInterval(timer); return; }
            tick();
        }, 1000);

        // Count-up numbers do not need the chart library.
        renderKpis();

        loadEcharts().then(function () {
            render();

            new MutationObserver(function () {
                Object.keys(charts).forEach(function (key) { charts[key].dispose(); delete charts[key]; });
                try { render(); } catch (error) { showError(root, error); }
            }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

            if (window.ResizeObserver) {
                new ResizeObserver(function () {
                    Object.keys(charts).forEach(function (key) { charts[key].resize(); });
                }).observe(root);
            }
        }).catch(function (error) { showError(root, error); });

        document.addEventListener('executive-dashboard-updated', function (event) {
            if (!root.isConnected) { return; }
            var detail = event.detail || {};
            try { self.update(detail.snapshot || (detail[0] && detail[0].snapshot)); } catch (error) { showError(root, error); }
        });
    }

    function boot(root) {
        if (root.dataset.xdReady) { return; }
        root.dataset.xdReady = '1';

        try {
            new Dashboard(root);
        } catch (error) {
            showError(root, error);
        }
    }

    function scan() {
        document.querySelectorAll('.xd:not([data-xd-ready])').forEach(boot);
    }

    new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', scan);
    document.addEventListener('livewire:navigated', scan);
    scan();
})();
