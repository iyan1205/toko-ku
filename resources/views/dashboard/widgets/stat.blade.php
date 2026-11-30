{{-- Widget kartu angka. $w: atribut x-ui.stat-card dari DashboardWidgetService::stat(). --}}
<x-ui.stat-card class="h-full" :label="$w['label']" :value="$w['value']" :icon="$w['icon']" :color="$w['color']"
                :hint="$w['hint']" :href="$w['href']" :trend="$w['trend']" :trend-direction="$w['trendDirection']" />
