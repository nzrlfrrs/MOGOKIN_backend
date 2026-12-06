<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import AdminLayout from '../../layouts/AdminLayout.vue';

const props = defineProps({
    period: { type: String, default: 'today' },
    periodLabel: { type: String, default: 'Hari Ini' },
    montirAktifCount: { type: Number, default: 0 },
    montirTerdaftarCount: { type: Number, default: 0 },
    montirMenungguAccCount: { type: Number, default: 0 },
    orderCount: { type: Number, default: 0 },
    orderDelta: { type: Number, default: 0 },
    volumeTransaksi: { type: Number, default: 0 },
    volumeDelta: { type: Number, default: 0 },
    feePlatform: { type: Number, default: 0 },
    feeDelta: { type: Number, default: 0 },
    montirList: { type: Array, default: () => [] },
    activeOrders: { type: Array, default: () => [] },
});

const mapContainer = ref(null);
const isRefreshingMap = ref(false);
const montirItems = ref(Array.isArray(props.montirList) ? [...props.montirList] : []);
const orderItems = ref(Array.isArray(props.activeOrders) ? [...props.activeOrders] : []);
const lastUpdatedAt = ref(formatCurrentWibTime());

// Interactive directory filter & selection
const mapFilter = ref('all'); // 'all' | 'online' | 'offline' | 'sos'
const mapSearch = ref('');
const selectedPinKey = ref(null);
const isDirectoryOpen = ref(false);

// Real-time time & weather adaptive map state
const mapThemePreference = ref('auto'); // 'auto' | 'day' | 'night'
const wibHour = ref(getCurrentWibHour());
const wibClock = ref(formatCurrentWibClock());
const weather = ref({
    loaded: false,
    tempC: null,
    code: null,
    isDay: null,
    condition: 'Memuat cuaca...',
    atmosphere: 'clear', // 'clear' | 'cloudy' | 'rain' | 'storm' | 'fog'
});

let map = null;
let tileLayer = null;
let markersLayer = null;
let pollTimer = null;
let clockTimer = null;
let weatherTimer = null;
let pollController = null;
let weatherController = null;
let mapResizeObserver = null;
const markerRegistry = new Map();

const semarangCenter = [-6.9897, 110.4229];

function getCurrentWibHour() {
    try {
        const parts = new Intl.DateTimeFormat('en-GB', {
            hour: '2-digit',
            hour12: false,
            timeZone: 'Asia/Jakarta',
        }).formatToParts(new Date());
        const hourPart = parts.find((p) => p.type === 'hour');
        return Number(hourPart?.value ?? new Date().getHours());
    } catch {
        return new Date().getHours();
    }
}

function formatCurrentWibClock() {
    try {
        return new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
            timeZone: 'Asia/Jakarta',
        }).format(new Date()).replace(/\./g, ':');
    } catch {
        return new Date().toTimeString().slice(0, 5);
    }
}

function formatCurrentWibTime() {
    try {
        return new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
            timeZone: 'Asia/Jakarta',
        }).format(new Date()).replace(/\./g, ':');
    } catch {
        return new Date().toTimeString().slice(0, 8);
    }
}

function formatRupiah(value) {
    return new Intl.NumberFormat('id-ID').format(Math.round(value || 0));
}

function selectPeriod(newPeriod) {
    if (newPeriod === props.period) return;
    router.get('/admin/overview', { period: newPeriod }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function hasValidCoords(item) {
    const lat = Number(item?.latitude);
    const lng = Number(item?.longitude);
    return Number.isFinite(lat) && Number.isFinite(lng) && lat !== 0 && lng !== 0;
}

const timePhase = computed(() => {
    const h = wibHour.value;
    if (h >= 18 || h < 6) return 'malam';
    if (h >= 16) return 'senja';
    if (h >= 11) return 'siang';
    return 'pagi';
});

const timePhaseLabel = computed(() => {
    if (timePhase.value === 'malam') return 'Malam';
    if (timePhase.value === 'senja') return 'Senja';
    if (timePhase.value === 'siang') return 'Siang';
    return 'Pagi';
});

const effectiveMapTheme = computed(() => {
    if (mapThemePreference.value === 'night') return 'night';
    if (mapThemePreference.value === 'day') return 'day';
    if (weather.value.loaded && weather.value.isDay !== null) {
        return weather.value.isDay === 0 ? 'night' : 'day';
    }
    return timePhase.value === 'malam' ? 'night' : 'day';
});

const isDarkMap = computed(() => effectiveMapTheme.value === 'night');
const isTwilightAtmosphere = computed(
    () => !isDarkMap.value && mapThemePreference.value === 'auto' && timePhase.value === 'senja',
);

function resolveOperationalState(m) {
    if (m?.operational_state) return m.operational_state;
    return m?.is_online ? 'online_idle' : 'offline';
}

function isBusyState(state) {
    return state === 'en_route' || state === 'inspecting' || state === 'waiting_payment';
}

const onlineMontirs = computed(() => montirItems.value.filter((m) => Boolean(m.is_online)));
const busyMontirs = computed(() => montirItems.value.filter((m) => isBusyState(resolveOperationalState(m))));
const offlineMontirs = computed(() => montirItems.value.filter((m) => resolveOperationalState(m) === 'offline'));
const activeOrdersCount = computed(() => orderItems.value.length);

const filteredDirectoryItems = computed(() => {
    const q = mapSearch.value.trim().toLowerCase();
    const items = [];

    if (mapFilter.value === 'all' || mapFilter.value === 'sos') {
        orderItems.value.forEach((order) => {
            items.push({
                key: `sos:${order.id}`,
                kind: 'sos',
                id: order.id,
                title: order.service_code || `SOS #${order.id}`,
                subtitle: `${order.rider_name || 'Pengendara'} • ${order.problem_label || order.problem_type || 'Darurat'}`,
                meta: order.pickup_address || order.status_label || '-',
                badgeLabel: 'SOS',
                latitude: Number(order.latitude),
                longitude: Number(order.longitude),
                hasCoords: hasValidCoords(order),
                raw: order,
            });
        });
    }

    if (mapFilter.value === 'all' || mapFilter.value === 'online' || mapFilter.value === 'busy' || mapFilter.value === 'offline') {
        montirItems.value.forEach((m) => {
            const state = resolveOperationalState(m);
            const isOnline = Boolean(m.is_online);
            if (mapFilter.value === 'online' && !isOnline) return;
            if (mapFilter.value === 'busy' && !isBusyState(state)) return;
            if (mapFilter.value === 'offline' && state !== 'offline') return;

            const orderSuffix = m.active_order?.service_code ? ` • ${m.active_order.service_code}` : '';
            items.push({
                key: `mitra:${m.id}`,
                kind: state,
                id: m.id,
                title: m.workshop_name || 'Bengkel Mitra',
                subtitle: [m.name || 'Montir', m.phone || '-'].join(' • ') + orderSuffix,
                meta: m.workshop_address && m.workshop_address !== '-' ? m.workshop_address : 'Area Semarang',
                badgeLabel: m.operational_label || m.status_label || (isOnline ? 'Siaga Online' : 'Offline'),
                latitude: Number(m.latitude),
                longitude: Number(m.longitude),
                hasCoords: hasValidCoords(m),
                raw: m,
            });
        });
    }

    if (!q) return items;

    return items.filter((item) =>
        `${item.title} ${item.subtitle} ${item.meta}`.toLowerCase().includes(q),
    );
});

function classifyWmoWeather(code) {
    const n = Number(code);
    if (n === 0) return { label: 'Cerah', atmosphere: 'clear' };
    if (n === 1 || n === 2) return { label: 'Cerah Berawan', atmosphere: 'clear' };
    if (n === 3) return { label: 'Berawan', atmosphere: 'cloudy' };
    if (n === 45 || n === 48) return { label: 'Berkabut', atmosphere: 'fog' };
    if ((n >= 51 && n <= 67) || (n >= 80 && n <= 82)) return { label: 'Hujan', atmosphere: 'rain' };
    if (n >= 95 && n <= 99) return { label: 'Badai Petir', atmosphere: 'storm' };
    return { label: 'Berawan', atmosphere: 'cloudy' };
}

function fetchRealtimeWeather() {
    if (weatherController) {
        weatherController.abort();
    }
    weatherController = new AbortController();

    const url = `https://api.open-meteo.com/v1/forecast?latitude=${semarangCenter[0]}&longitude=${semarangCenter[1]}&current=temperature_2m,weather_code,is_day,wind_speed_10m&timezone=Asia%2FJakarta`;

    fetch(url, { signal: weatherController.signal })
        .then((res) => {
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            return res.json();
        })
        .then((payload) => {
            const current = payload?.current;
            if (!current) return;
            const info = classifyWmoWeather(current.weather_code);
            weather.value = {
                loaded: true,
                tempC: Math.round(Number(current.temperature_2m)),
                code: current.weather_code,
                isDay: current.is_day === 0 || current.is_day === 1 ? Number(current.is_day) : null,
                condition: info.label,
                atmosphere: info.atmosphere,
            };
        })
        .catch(() => {
            if (!weather.value.loaded) {
                weather.value = {
                    loaded: false,
                    tempC: null,
                    code: null,
                    isDay: null,
                    condition: timePhase.value === 'malam' ? 'Mode Malam' : 'Mode Siang',
                    atmosphere: 'clear',
                };
            }
        });
}

function applyMapTiles() {
    if (!map || tileLayer) return;

    tileLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution:
            '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);
}

const MITRA_ICON_SPECS = {
    online_idle: ['#10B981', 'rgba(16,185,129,0.45)', 22, true],
    en_route: ['#2563EB', 'rgba(37,99,235,0.45)', 24, true],
    inspecting: ['#F59E0B', 'rgba(245,158,11,0.45)', 24, true],
    waiting_payment: ['#7C3AED', 'rgba(124,58,237,0.45)', 24, true],
    offline: ['#64748B', 'rgba(15,23,42,0.35)', 20, false],
};

function makeStatusCircleIcon(fillHex, shadowRgba, size = 22, innerDot = true, anchorOffsetX = 0) {
    const outer = document.createElement('div');
    outer.style.backgroundColor = fillHex;
    outer.style.width = `${size}px`;
    outer.style.height = `${size}px`;
    outer.style.borderRadius = '50%';
    outer.style.border = '3px solid #FFFFFF';
    outer.style.boxShadow = `0 2px 8px ${shadowRgba}`;
    outer.style.display = 'flex';
    outer.style.alignItems = 'center';
    outer.style.justifyContent = 'center';
    outer.style.boxSizing = 'border-box';

    if (innerDot) {
        const dot = document.createElement('div');
        dot.style.width = '6px';
        dot.style.height = '6px';
        dot.style.borderRadius = '50%';
        dot.style.backgroundColor = '#FFFFFF';
        outer.appendChild(dot);
    }

    return L.divIcon({
        className: 'custom-div-icon',
        html: outer.outerHTML,
        iconSize: [size, size],
        iconAnchor: [size / 2 + anchorOffsetX, size / 2],
    });
}

function getMitraIcon(state, isOnline, anchorOffsetX = 0) {
    const resolvedState = MITRA_ICON_SPECS[state] ? state : (isOnline ? 'online_idle' : 'offline');
    if (anchorOffsetX === 0 && mitraIcons[resolvedState]) {
        return mitraIcons[resolvedState];
    }
    const [fillHex, shadowRgba, size, innerDot] = MITRA_ICON_SPECS[resolvedState];
    return makeStatusCircleIcon(fillHex, shadowRgba, size, innerDot, anchorOffsetX);
}

const mitraIcons = {
    online_idle: makeStatusCircleIcon(...MITRA_ICON_SPECS.online_idle),
    en_route: makeStatusCircleIcon(...MITRA_ICON_SPECS.en_route),
    inspecting: makeStatusCircleIcon(...MITRA_ICON_SPECS.inspecting),
    waiting_payment: makeStatusCircleIcon(...MITRA_ICON_SPECS.waiting_payment),
    offline: makeStatusCircleIcon(...MITRA_ICON_SPECS.offline),
};

const sosIcon = L.divIcon({
    className: 'custom-div-icon',
    html: '<div class="sos-marker-wrap" aria-label="Order Darurat SOS" style="position:relative;width:36px;height:36px;display:flex;align-items:center;justify-content:center;overflow:visible;"><span class="sos-marker-ring" style="position:absolute;inset:0;border-radius:50%;background-color:rgba(225,29,46,0.34);"></span><span class="sos-marker-core" style="position:relative;z-index:2;width:28px;height:28px;border-radius:50%;background-color:#E11D2E;border:2.5px solid #FFFFFF;color:#FFFFFF;font-size:9px;font-weight:800;line-height:1;letter-spacing:0.02em;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(225,29,46,0.45);box-sizing:border-box;">SOS</span></div>',
    iconSize: [36, 36],
    iconAnchor: [18, 18],
});

function buildOrderPopup(order) {
    const container = document.createElement('div');
    container.style.minWidth = '220px';
    container.style.fontFamily = "'Plus Jakarta Sans', sans-serif";

    const header = document.createElement('div');
    header.style.display = 'flex';
    header.style.justifyContent = 'space-between';
    header.style.alignItems = 'center';
    header.style.gap = '8px';
    header.style.marginBottom = '6px';

    const codeEl = document.createElement('strong');
    codeEl.style.fontSize = '12px';
    codeEl.style.fontFamily = "'JetBrains Mono', monospace";
    codeEl.style.color = '#0B1B33';
    codeEl.textContent = order.service_code || `ORDER #${order.id ?? ''}`;

    const badgeEl = document.createElement('span');
    badgeEl.style.fontSize = '10px';
    badgeEl.style.fontWeight = '700';
    badgeEl.style.padding = '2px 8px';
    badgeEl.style.borderRadius = '9999px';
    badgeEl.style.backgroundColor = '#FEF2F2';
    badgeEl.style.color = '#DC2626';
    badgeEl.style.border = '1px solid #FECACA';
    badgeEl.textContent = 'SOS DARURAT';

    header.appendChild(codeEl);
    header.appendChild(badgeEl);
    container.appendChild(header);

    const makeRow = (label, value) => {
        const row = document.createElement('div');
        row.style.fontSize = '12px';
        row.style.color = '#475569';
        row.style.marginBottom = '3px';
        row.appendChild(document.createTextNode(`${label}: `));
        const valEl = document.createElement('strong');
        valEl.style.color = '#0B1B33';
        valEl.textContent = value || '-';
        row.appendChild(valEl);
        return row;
    };

    container.appendChild(makeRow('Pengendara', order.rider_name));
    if (order.rider_phone && order.rider_phone !== '-') {
        container.appendChild(makeRow('Kontak', order.rider_phone));
    }
    container.appendChild(makeRow('Kendala', order.problem_label || order.problem_type));
    container.appendChild(makeRow('Status', order.status_label || order.status));
    if (order.mitra_name) {
        container.appendChild(makeRow('Montir', order.mitra_name));
    }

    if (order.pickup_address) {
        const addrRow = document.createElement('div');
        addrRow.style.fontSize = '11px';
        addrRow.style.color = '#64748B';
        addrRow.style.marginTop = '4px';
        addrRow.textContent = order.pickup_address;
        container.appendChild(addrRow);
    }

    const detailUrl =
        typeof order.detail_url === 'string' && /^\/admin\/orders\/\d+$/.test(order.detail_url)
            ? order.detail_url
            : Number.isInteger(Number(order.id))
              ? `/admin/orders/${Number(order.id)}`
              : null;

    if (detailUrl) {
        const footer = document.createElement('div');
        footer.style.marginTop = '8px';
        footer.style.paddingTop = '8px';
        footer.style.borderTop = '1px solid #E2E8F0';

        const linkEl = document.createElement('a');
        linkEl.href = detailUrl;
        linkEl.textContent = 'Lihat Detail Pesanan';
        linkEl.style.fontSize = '12px';
        linkEl.style.fontWeight = '700';
        linkEl.style.color = '#E11D2E';
        linkEl.style.textDecoration = 'none';
        linkEl.addEventListener('click', (event) => {
            event.preventDefault();
            router.visit(detailUrl);
        });
        footer.appendChild(linkEl);
        container.appendChild(footer);
    }

    return container;
}

function buildMontirPopup(m) {
    const container = document.createElement('div');
    container.style.minWidth = '195px';
    container.style.fontFamily = "'Plus Jakarta Sans', sans-serif";

    const header = document.createElement('div');
    header.style.display = 'flex';
    header.style.justifyContent = 'space-between';
    header.style.alignItems = 'center';
    header.style.marginBottom = '6px';
    header.style.gap = '8px';

    const workshopEl = document.createElement('strong');
    workshopEl.style.fontSize = '13px';
    workshopEl.style.color = '#0B1B33';
    workshopEl.textContent = m.workshop_name || 'Bengkel Mitra';

    const state = resolveOperationalState(m);
    const badgePalette = {
        online_idle: { bg: '#ECFDF5', color: '#059669', border: '#A7F3D0', label: 'SIAGA ONLINE' },
        en_route: { bg: '#EFF6FF', color: '#1D4ED8', border: '#BFDBFE', label: (m.operational_label || 'MENUJU LOKASI').toUpperCase() },
        inspecting: { bg: '#FFFBEB', color: '#B45309', border: '#FDE68A', label: (m.operational_label || 'INSPEKSI').toUpperCase() },
        waiting_payment: { bg: '#F5F3FF', color: '#6D28D9', border: '#DDD6FE', label: 'MENUNGGU BAYAR' },
        offline: { bg: '#F1F5F9', color: '#64748B', border: '#CBD5E1', label: 'OFFLINE' },
    }[state] || { bg: '#F1F5F9', color: '#64748B', border: '#CBD5E1', label: 'OFFLINE' };

    const badgeEl = document.createElement('span');
    badgeEl.style.fontSize = '10px';
    badgeEl.style.fontWeight = '700';
    badgeEl.style.padding = '2px 8px';
    badgeEl.style.borderRadius = '9999px';
    badgeEl.style.whiteSpace = 'nowrap';
    badgeEl.style.backgroundColor = badgePalette.bg;
    badgeEl.style.color = badgePalette.color;
    badgeEl.style.border = `1px solid ${badgePalette.border}`;
    badgeEl.textContent = badgePalette.label;

    header.appendChild(workshopEl);
    header.appendChild(badgeEl);
    container.appendChild(header);

    if (m.emergency_24h) {
        const emgEl = document.createElement('div');
        emgEl.style.display = 'inline-block';
        emgEl.style.fontSize = '10px';
        emgEl.style.fontWeight = '700';
        emgEl.style.padding = '2px 7px';
        emgEl.style.borderRadius = '9999px';
        emgEl.style.marginBottom = '6px';
        emgEl.style.backgroundColor = '#F0FDFA';
        emgEl.style.color = '#0F766E';
        emgEl.style.border = '1px solid #99F6E4';
        emgEl.textContent = 'Siaga 24 Jam';
        container.appendChild(emgEl);
    }

    const montirRow = document.createElement('div');
    montirRow.style.fontSize = '12px';
    montirRow.style.color = '#475569';
    montirRow.style.marginBottom = '2px';
    montirRow.appendChild(document.createTextNode('Montir: '));
    const montirNameEl = document.createElement('strong');
    montirNameEl.style.color = '#0B1B33';
    montirNameEl.textContent = m.name || '-';
    montirRow.appendChild(montirNameEl);
    container.appendChild(montirRow);

    const phoneRow = document.createElement('div');
    phoneRow.style.fontSize = '11px';
    phoneRow.style.color = '#64748B';
    phoneRow.textContent = `Kontak: ${m.phone || '-'}`;
    container.appendChild(phoneRow);

    if (m.workshop_address && m.workshop_address !== '-') {
        const addrRow = document.createElement('div');
        addrRow.style.fontSize = '11px';
        addrRow.style.color = '#64748B';
        addrRow.style.marginTop = '4px';
        addrRow.textContent = m.workshop_address;
        container.appendChild(addrRow);
    }

    if (m.active_order && m.active_order.service_code) {
        const orderBox = document.createElement('div');
        orderBox.style.marginTop = '8px';
        orderBox.style.paddingTop = '8px';
        orderBox.style.borderTop = '1px solid #E2E8F0';
        orderBox.style.fontSize = '11.5px';

        const orderInfo = document.createElement('div');
        orderInfo.style.color = '#0B1B33';
        orderInfo.style.fontWeight = '700';
        orderInfo.textContent = `Order Aktif: ${m.active_order.service_code}`;
        orderBox.appendChild(orderInfo);

        if (m.active_order.rider_name) {
            const riderInfo = document.createElement('div');
            riderInfo.style.color = '#475569';
            riderInfo.style.fontSize = '11px';
            riderInfo.textContent = `Pengendara: ${m.active_order.rider_name}`;
            orderBox.appendChild(riderInfo);
        }

        const detailUrl =
            typeof m.active_order.detail_url === 'string' && /^\/admin\/orders\/\d+$/.test(m.active_order.detail_url)
                ? m.active_order.detail_url
                : null;
        if (detailUrl) {
            const linkEl = document.createElement('a');
            linkEl.href = detailUrl;
            linkEl.textContent = 'Buka Timeline Order';
            linkEl.style.display = 'inline-block';
            linkEl.style.marginTop = '4px';
            linkEl.style.fontSize = '11.5px';
            linkEl.style.fontWeight = '700';
            linkEl.style.color = badgePalette.color;
            linkEl.style.textDecoration = 'none';
            linkEl.addEventListener('click', (event) => {
                event.preventDefault();
                router.visit(detailUrl);
            });
            orderBox.appendChild(linkEl);
        }

        container.appendChild(orderBox);
    }

    return container;
}

function fitMapToPins(montirData = montirItems.value, ordersData = orderItems.value, options = {}) {
    if (!map) return;

    const { clearSelection = false } = options;
    if (clearSelection) {
        selectedPinKey.value = null;
        map.closePopup();
    }

    const list = Array.isArray(montirData) ? montirData.filter(hasValidCoords) : [];
    const orders = Array.isArray(ordersData) ? ordersData.filter(hasValidCoords) : [];

    let coords = [];
    if (mapFilter.value === 'online') {
        coords = list.filter((m) => m.is_online).map((m) => [Number(m.latitude), Number(m.longitude)]);
    } else if (mapFilter.value === 'busy') {
        coords = list.filter((m) => isBusyState(resolveOperationalState(m))).map((m) => [Number(m.latitude), Number(m.longitude)]);
    } else if (mapFilter.value === 'offline') {
        coords = list.filter((m) => resolveOperationalState(m) === 'offline').map((m) => [Number(m.latitude), Number(m.longitude)]);
    } else if (mapFilter.value === 'sos') {
        coords = orders.map((o) => [Number(o.latitude), Number(o.longitude)]);
    } else {
        const priorityCoords = [
            ...list.filter((m) => m.is_online).map((m) => [Number(m.latitude), Number(m.longitude)]),
            ...orders.map((o) => [Number(o.latitude), Number(o.longitude)]),
        ];
        coords = priorityCoords.length > 0
            ? priorityCoords
            : list.map((m) => [Number(m.latitude), Number(m.longitude)]);
    }

    const isDrawerCoveringDesktop = isDirectoryOpen.value && window.innerWidth > 768;

    if (coords.length === 0) {
        map.setView(semarangCenter, 13);
        return;
    }
    if (coords.length === 1) {
        if (isDrawerCoveringDesktop) {
            const projected = map.project(coords[0], 15);
            const shiftedLatLng = map.unproject(L.point(projected.x + 150, projected.y), 15);
            map.flyTo(shiftedLatLng, 15, { duration: 0.7 });
        } else {
            map.flyTo(coords[0], 15, { duration: 0.7 });
        }
        return;
    }

    const bounds = L.latLngBounds(coords);
    map.fitBounds(bounds, {
        paddingTopLeft: [44, 72],
        paddingBottomRight: [isDrawerCoveringDesktop ? 376 : 44, 44],
        maxZoom: 15,
    });
}

function updateMarkers(montirData, ordersData = orderItems.value) {
    if (!markersLayer) return;

    const previouslySelected = selectedPinKey.value;
    const hadOpenPopup = previouslySelected && markerRegistry.get(previouslySelected)?.isPopupOpen?.();

    markersLayer.clearLayers();
    markerRegistry.clear();

    montirItems.value = Array.isArray(montirData) ? [...montirData] : [];
    orderItems.value = Array.isArray(ordersData) ? [...ordersData] : [];

    const showOnline = mapFilter.value === 'all' || mapFilter.value === 'online';
    const showBusy = mapFilter.value === 'all' || mapFilter.value === 'busy';
    const showOffline = mapFilter.value === 'all' || mapFilter.value === 'offline';
    const showSos = mapFilter.value === 'all' || mapFilter.value === 'sos';

    montirItems.value.forEach((m) => {
        if (!hasValidCoords(m)) return;
        const state = resolveOperationalState(m);
        const isOnline = Boolean(m.is_online);
        const busy = isBusyState(state);

        if (mapFilter.value === 'online' && !isOnline) return;
        if (mapFilter.value === 'busy' && !busy) return;
        if (mapFilter.value === 'offline' && state !== 'offline') return;
        if (mapFilter.value === 'sos') return;
        if (mapFilter.value === 'all' && !(showOnline || showBusy || showOffline)) return;

        const key = `mitra:${m.id}`;
        const mLat = Number(m.latitude);
        const mLng = Number(m.longitude);
        const activeOrder = m.active_order;
        const pLat = activeOrder?.pickup_latitude !== null && activeOrder?.pickup_latitude !== undefined
            ? Number(activeOrder.pickup_latitude)
            : NaN;
        const pLng = activeOrder?.pickup_longitude !== null && activeOrder?.pickup_longitude !== undefined
            ? Number(activeOrder.pickup_longitude)
            : NaN;
        const hasPickupCoords = Number.isFinite(pLat) && Number.isFinite(pLng) && (Math.abs(pLat) > 0.0001 || Math.abs(pLng) > 0.0001);
        const degDistance = hasPickupCoords ? Math.hypot(pLat - mLat, pLng - mLng) : Infinity;

        if (busy && hasPickupCoords && degDistance > 0.00014) {
            const lineColor = state === 'en_route'
                ? '#2563EB'
                : (state === 'waiting_payment' ? '#7C3AED' : '#F59E0B');
            L.polyline([[mLat, mLng], [pLat, pLng]], {
                color: lineColor,
                weight: 3,
                opacity: 0.78,
                dashArray: '6 6',
                interactive: false,
            }).addTo(markersLayer);
        }

        const shouldOffsetPin = (state === 'inspecting' || state === 'waiting_payment') && hasPickupCoords && degDistance <= 0.00018;
        const icon = getMitraIcon(state, isOnline, shouldOffsetPin ? 14 : 0);
        const marker = L.marker([mLat, mLng], {
            icon,
            zIndexOffset: busy ? 250 : isOnline ? 100 : 0,
        }).bindPopup(buildMontirPopup(m));
        marker.on('click', () => {
            selectedPinKey.value = key;
        });
        markersLayer.addLayer(marker);
        markerRegistry.set(key, marker);
    });

    if (showSos) {
        orderItems.value.forEach((order) => {
            if (!hasValidCoords(order)) return;
            const key = `sos:${order.id}`;
            const marker = L.marker([Number(order.latitude), Number(order.longitude)], {
                icon: sosIcon,
                zIndexOffset: 500,
            }).bindPopup(buildOrderPopup(order));
            marker.on('click', () => {
                selectedPinKey.value = key;
            });
            markersLayer.addLayer(marker);
            markerRegistry.set(key, marker);
        });
    }

    if (hadOpenPopup && markerRegistry.has(previouslySelected)) {
        markerRegistry.get(previouslySelected).openPopup();
    }
}

function toggleDirectoryDrawer(forceState = null) {
    isDirectoryOpen.value = typeof forceState === 'boolean' ? forceState : !isDirectoryOpen.value;
}

function handleDirectoryKeydown(event) {
    if (event.key === 'Escape' && isDirectoryOpen.value) {
        isDirectoryOpen.value = false;
    }
}

function focusDirectoryItem(item) {
    if (!map || !item || !item.hasCoords) return;

    selectedPinKey.value = item.key;

    const targetLatLng = [item.latitude, item.longitude];
    const isNarrowViewport = window.innerWidth <= 768;

    if (isNarrowViewport && isDirectoryOpen.value) {
        isDirectoryOpen.value = false;
    }

    // Jika sidebar drawer terbuka di layar lebar, geser pusat pandang sedikit ke kanan
    // dalam koordinat proyeksi sehingga pin & popup tampil lega di sisi kiri drawer.
    if (!isNarrowViewport && isDirectoryOpen.value) {
        const projected = map.project(targetLatLng, 16);
        const shiftedLatLng = map.unproject(L.point(projected.x + 150, projected.y), 16);
        map.flyTo(shiftedLatLng, 16, { duration: 0.85, easeLinearity: 0.25 });
    } else {
        map.flyTo(targetLatLng, 16, { duration: 0.85, easeLinearity: 0.25 });
    }

    const marker = markerRegistry.get(item.key);
    if (marker) {
        map.once('moveend', () => {
            if (selectedPinKey.value === item.key) {
                marker.openPopup();
            }
        });
        marker.openPopup();
    }

    if (window.innerWidth <= 1024 && mapContainer.value) {
        mapContainer.value.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function selectMapFilter(nextFilter, scrollToMap = false) {
    mapFilter.value = nextFilter;
    updateMarkers(montirItems.value, orderItems.value);
    fitMapToPins(montirItems.value, orderItems.value, { clearSelection: true });
    if (scrollToMap && mapContainer.value) {
        mapContainer.value.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function fetchMontirSebaran() {
    if (pollController) {
        pollController.abort();
    }
    pollController = new AbortController();
    isRefreshingMap.value = true;

    fetch('/admin/montir-sebaran', {
        signal: pollController.signal,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    })
        .then((res) => {
            if (res.status === 401 || res.status === 419 || res.redirected || res.url.includes('/admin/login')) {
                if (pollTimer) {
                    clearInterval(pollTimer);
                    pollTimer = null;
                }
                if (document.visibilityState === 'visible') {
                    window.dispatchEvent(
                        new CustomEvent('mogokin:session-expired', {
                            detail: { reason: res.status === 419 ? 'expired' : 'logged_out' },
                        })
                    );
                }
                return null;
            }
            if (!res.ok) return null;
            return res.json();
        })
        .then((res) => {
            if (!res) return;
            if (markersLayer && map && res.success && res.data) {
                updateMarkers(res.data, Array.isArray(res.active_orders) ? res.active_orders : orderItems.value);
                lastUpdatedAt.value = res.updated_at || formatCurrentWibTime();
            }
        })
        .catch((err) => {
            if (err?.name !== 'AbortError') {
                console.error('Gagal memperbarui radar sebaran montir:', err);
            }
        })
        .finally(() => {
            isRefreshingMap.value = false;
        });
}

watch(
    [() => props.montirList, () => props.activeOrders],
    ([nextList, nextOrders]) => {
        if (markersLayer && map) {
            updateMarkers(nextList, nextOrders);
            lastUpdatedAt.value = formatCurrentWibTime();
        }
    },
    { deep: true },
);

watch(isDarkMap, () => {
    applyMapTiles();
});

onMounted(() => {
    if (!mapContainer.value) return;

    map = L.map(mapContainer.value).setView(semarangCenter, 13);
    applyMapTiles();

    markersLayer = L.layerGroup().addTo(map);
    updateMarkers(props.montirList, props.activeOrders);
    fitMapToPins(props.montirList, props.activeOrders);

    fetchRealtimeWeather();

    pollTimer = setInterval(fetchMontirSebaran, 15000);
    clockTimer = setInterval(() => {
        wibHour.value = getCurrentWibHour();
        wibClock.value = formatCurrentWibClock();
    }, 30000);
    weatherTimer = setInterval(fetchRealtimeWeather, 600000);

    window.addEventListener('keydown', handleDirectoryKeydown);
    if (typeof ResizeObserver !== 'undefined' && mapContainer.value) {
        mapResizeObserver = new ResizeObserver(() => {
            map?.invalidateSize();
        });
        mapResizeObserver.observe(mapContainer.value);
    }
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleDirectoryKeydown);
    if (mapResizeObserver) {
        mapResizeObserver.disconnect();
        mapResizeObserver = null;
    }
    if (pollTimer) clearInterval(pollTimer);
    if (clockTimer) clearInterval(clockTimer);
    if (weatherTimer) clearInterval(weatherTimer);
    if (pollController) pollController.abort();
    if (weatherController) weatherController.abort();
    markerRegistry.clear();
    markersLayer = null;
    tileLayer = null;
    if (map) {
        map.remove();
        map = null;
    }
});
</script>

<template>
    <AdminLayout title="Overview & Sebaran Montir" pageTitle="Ringkasan & Sebaran Montir">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <!-- Top Filter Bar: Period Selector -->
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div>
                    <h1 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">Dashboard Kinerja Layanan</h1>
                    <p style="font-size: 13px; color: var(--color-neutral-500); margin: 2px 0 0 0;">
                        Memantau armada montir siaga dan aktivitas transaksi secara langsung di area Semarang.
                    </p>
                </div>

                <!-- Period Toggle -->
                <div style="display: flex; align-items: center; gap: 8px; background: var(--color-neutral-0); padding: 4px; border-radius: 12px; border: 1px solid var(--color-neutral-200);">
                    <span style="font-size: 12px; font-weight: 600; color: var(--color-neutral-500); padding-left: 12px;">Periode:</span>
                    <button
                        type="button"
                        class="period-btn"
                        :class="{ active: period === 'today' }"
                        @click="selectPeriod('today')"
                    >
                        Hari Ini
                    </button>
                    <button
                        type="button"
                        class="period-btn"
                        :class="{ active: period === 'week' }"
                        @click="selectPeriod('week')"
                    >
                        7 Hari
                    </button>
                    <button
                        type="button"
                        class="period-btn"
                        :class="{ active: period === 'month' }"
                        @click="selectPeriod('month')"
                    >
                        Bulan Ini
                    </button>
                </div>
            </div>

            <!-- 6 Metric Cards Grid -->
            <div class="metrics-grid">
                <button
                    type="button"
                    class="metric-card metric-card--interactive"
                    @click="selectMapFilter('online', true)"
                >
                    <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                        <span class="metric-label">Montir Siaga</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-green-bg); color: var(--color-green); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <circle cx="12" cy="12" r="3" fill="currentColor" />
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value">{{ montirAktifCount }}</div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); display: flex; align-items: center; gap: 6px;">
                        <span style="width: 8px; height: 8px; border-radius: 50%; background-color: var(--color-green); display: inline-block;" />
                        <span>Klik untuk fokus bengkel online di peta</span>
                    </div>
                </button>

                <button
                    type="button"
                    class="metric-card metric-card--interactive"
                    @click="selectMapFilter('all', true)"
                >
                    <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                        <span class="metric-label">Montir Terdaftar</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-blue-bg); color: var(--color-blue); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                                <circle cx="9" cy="7" r="4" />
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value">{{ montirTerdaftarCount }}</div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); display: flex; align-items: center; gap: 6px;">
                        <span>Total akun mitra bengkel terdaftar</span>
                    </div>
                </button>

                <div class="metric-card">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="metric-label">Montir Menunggu Acc</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-amber-bg); color: var(--color-amber); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <polyline points="12 6 12 12 16 14" />
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value">{{ montirMenungguAccCount }}</div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); display: flex; align-items: center; gap: 6px;">
                        <span>Pengajuan verifikasi berkas pending</span>
                    </div>
                </div>

                <div class="metric-card">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="metric-label">Pesanan ({{ periodLabel }})</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-blue-bg); color: var(--color-blue); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                <polyline points="14 2 14 8 20 8" />
                                <line x1="16" y1="13" x2="8" y2="13" />
                                <line x1="16" y1="17" x2="8" y2="17" />
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value">{{ orderCount }}</div>
                    <div class="metric-delta" :style="{ color: orderDelta >= 0 ? 'var(--color-green)' : 'var(--color-brand-red)' }">
                        <svg v-if="orderDelta >= 0" width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12 7l4 4-1.41 1.41L13 10.83V17h-2v-6.17l-1.59 1.58L8 11l4-4z" clip-rule="evenodd" /></svg>
                        <svg v-else width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12 13l-4-4 1.41-1.41L11 9.17V3h2v6.17l1.59-1.58L16 9l-4 4z" clip-rule="evenodd" /></svg>
                        <span>{{ orderDelta >= 0 ? `+${orderDelta}` : orderDelta }} dibanding periode lalu</span>
                    </div>
                </div>

                <div class="metric-card">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="metric-label">Volume ({{ periodLabel }})</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: #FEF3C7; color: #D97706; display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <line x1="12" y1="1" x2="12" y2="23" />
                                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" />
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value" style="font-size: 26px;">Rp {{ formatRupiah(volumeTransaksi) }}</div>
                    <div class="metric-delta" :style="{ color: volumeDelta >= 0 ? 'var(--color-green)' : 'var(--color-brand-red)' }">
                        <span>Total nilai pembayaran lunas</span>
                    </div>
                </div>

                <div class="metric-card">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="metric-label">Komisi Platform 10%</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: rgba(225, 29, 46, 0.1); color: var(--color-brand-red); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z" />
                                <path d="M9 15l6-6" />
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value" style="font-size: 26px; color: var(--color-brand-red);">Rp {{ formatRupiah(feePlatform) }}</div>
                    <div style="font-size: 12px; color: var(--color-neutral-500);">
                        10% dari total tagihan servis
                    </div>
                </div>
            </div>

            <!-- Peta Sebaran Montir Real-time + Panel Interaktif -->
            <div class="map-section-card">
                <div class="map-section-header">
                    <div>
                        <h2 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0 0 4px 0;">
                            Peta Sebaran Montir &amp; Order Darurat (Real-time)
                        </h2>
                        <div style="font-size: 12px; color: var(--color-neutral-500);">
                            Diperbarui otomatis setiap 15 detik &bull; Terakhir diperbarui {{ lastUpdatedAt }} WIB
                        </div>
                    </div>

                    <div class="map-toolbar">
                        <!-- Mode Peta Siang / Malam / Otomatis -->
                        <div class="map-theme-toggle" role="group" aria-label="Mode Tampilan Peta">
                            <button
                                type="button"
                                class="map-theme-btn"
                                :class="{ active: mapThemePreference === 'auto' }"
                                @click="mapThemePreference = 'auto'"
                            >
                                Auto
                            </button>
                            <button
                                type="button"
                                class="map-theme-btn"
                                :class="{ active: mapThemePreference === 'day' }"
                                @click="mapThemePreference = 'day'"
                            >
                                Siang
                            </button>
                            <button
                                type="button"
                                class="map-theme-btn"
                                :class="{ active: mapThemePreference === 'night' }"
                                @click="mapThemePreference = 'night'"
                            >
                                Malam
                            </button>
                        </div>

                        <button
                            type="button"
                            class="btn btn-outline btn-sm map-drawer-toggle-btn"
                            :class="{ 'is-active': isDirectoryOpen }"
                            :aria-expanded="isDirectoryOpen"
                            aria-controls="map-directory-drawer"
                            @click="toggleDirectoryDrawer()"
                        >
                            <svg
                                width="14"
                                height="14"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.1"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <rect x="3" y="3" width="18" height="18" rx="2" />
                                <line x1="15" y1="3" x2="15" y2="21" />
                            </svg>
                            <span>{{ isDirectoryOpen ? 'Tutup Daftar' : 'Daftar Bengkel' }}</span>
                            <span class="map-toggle-count">{{ montirItems.length + activeOrdersCount }}</span>
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline btn-sm"
                            title="Tampilkan seluruh pin bengkel & SOS di peta"
                            @click="fitMapToPins(montirItems, orderItems, { clearSelection: true })"
                        >
                            <span>Semua Pin</span>
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline btn-sm map-refresh-btn"
                            :disabled="isRefreshingMap"
                            @click="fetchMontirSebaran"
                        >
                            <svg
                                width="14"
                                height="14"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                :class="{ 'spin-icon': isRefreshingMap }"
                                aria-hidden="true"
                            >
                                <polyline points="23 4 23 10 17 10" />
                                <polyline points="1 20 1 14 7 14" />
                                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15" />
                            </svg>
                            <span>{{ isRefreshingMap ? 'Memperbarui...' : 'Refresh Peta' }}</span>
                        </button>
                    </div>
                </div>

                <!-- 6-Color Operational Legend Bar -->
                <div class="map-legend-bar" aria-label="Legenda Warna Pin Peta">
                    <span class="map-legend-item">
                        <span class="map-legend-dot" style="background-color: #10B981;" />
                        Siaga Online
                    </span>
                    <span class="map-legend-item">
                        <span class="map-legend-dot" style="background-color: #2563EB;" />
                        Menuju Lokasi
                    </span>
                    <span class="map-legend-item">
                        <span class="map-legend-dot" style="background-color: #F59E0B;" />
                        Tiba / Inspeksi
                    </span>
                    <span class="map-legend-item">
                        <span class="map-legend-dot" style="background-color: #7C3AED;" />
                        Menunggu Bayar
                    </span>
                    <span class="map-legend-item">
                        <span class="map-legend-dot" style="background-color: #64748B;" />
                        Offline / Luring
                    </span>
                    <span class="map-legend-item">
                        <span class="map-legend-dot map-legend-dot--pulse" style="background-color: #DC2626;" />
                        Order SOS TKP
                    </span>
                </div>

                <!-- Layout Peta Full-Width + Slide-Over Sidebar Daftar Sebaran -->
                <div class="map-full-layout">
                    <div
                        class="map-stage"
                        :class="{
                            'map-stage--dark': isDarkMap,
                            'map-stage--twilight': isTwilightAtmosphere,
                            'map-stage--rain': weather.atmosphere === 'rain' || weather.atmosphere === 'storm',
                            'map-stage--cloudy': weather.atmosphere === 'cloudy' || weather.atmosphere === 'fog',
                            'map-stage--drawer-open': isDirectoryOpen,
                        }"
                    >
                        <div id="montir-map" ref="mapContainer" />

                        <!-- Weather & Time Atmospheric Layer (non-blocking) -->
                        <div class="map-atmosphere-layer" aria-hidden="true" />

                        <!-- Floating Realtime Clock + Weather HUD -->
                        <div class="map-weather-hud" :class="{ 'map-weather-hud--dark': isDarkMap }">
                            <span class="map-weather-icon" aria-hidden="true">
                                <svg v-if="weather.atmosphere === 'rain' || weather.atmosphere === 'storm'" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242" />
                                    <path d="M8 19v2" />
                                    <path d="M12 19v2" />
                                    <path d="M16 19v2" />
                                </svg>
                                <svg v-else-if="isDarkMap" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
                                </svg>
                                <svg v-else-if="weather.atmosphere === 'cloudy' || weather.atmosphere === 'fog'" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z" />
                                </svg>
                                <svg v-else width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="4" />
                                    <path d="M12 2v2" />
                                    <path d="M12 20v2" />
                                    <path d="m4.93 4.93 1.41 1.41" />
                                    <path d="m17.66 17.66 1.41 1.41" />
                                    <path d="M2 12h2" />
                                    <path d="M20 12h2" />
                                    <path d="m6.34 17.66-1.41 1.41" />
                                    <path d="m19.07 4.93-1.41 1.41" />
                                </svg>
                            </span>
                            <span class="map-weather-text">
                                <strong>{{ wibClock }} WIB</strong>
                                <span>&middot; {{ timePhaseLabel }}</span>
                                <span v-if="weather.condition">&middot; {{ weather.condition }}</span>
                                <strong v-if="weather.tempC !== null">{{ weather.tempC }}&deg;C</strong>
                            </span>
                        </div>

                        <!-- Slide-Over Interactive Directory Sidebar -->
                        <aside
                            id="map-directory-drawer"
                            class="map-directory map-directory--drawer"
                            :class="{ 'is-open': isDirectoryOpen }"
                            :aria-hidden="!isDirectoryOpen"
                            aria-label="Daftar Bengkel dan SOS"
                        >
                            <div class="map-drawer-header">
                                <div>
                                    <div class="map-drawer-title">Fokus Pin &amp; Daftar Bengkel</div>
                                    <div class="map-drawer-subtitle">Pilih titik untuk mengarahkan kamera peta</div>
                                </div>
                                <button
                                    type="button"
                                    class="map-drawer-close-btn"
                                    aria-label="Tutup daftar bengkel"
                                    title="Tutup panel (Esc)"
                                    @click="toggleDirectoryDrawer(false)"
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="9 18 15 12 9 6" />
                                    </svg>
                                </button>
                            </div>

                            <div class="map-directory-tabs" role="tablist" aria-label="Filter Titik Sebaran">
                                <button
                                    type="button"
                                    role="tab"
                                    class="map-dir-tab"
                                    :class="{ active: mapFilter === 'all' }"
                                    :aria-selected="mapFilter === 'all'"
                                    @click="selectMapFilter('all')"
                                >
                                    Semua
                                    <span class="map-dir-count">{{ montirItems.length + activeOrdersCount }}</span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="map-dir-tab map-dir-tab--online"
                                    :class="{ active: mapFilter === 'online' }"
                                    :aria-selected="mapFilter === 'online'"
                                    @click="selectMapFilter('online')"
                                >
                                    Online
                                    <span class="map-dir-count">{{ onlineMontirs.length }}</span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="map-dir-tab"
                                    :class="{ active: mapFilter === 'busy' }"
                                    :aria-selected="mapFilter === 'busy'"
                                    @click="selectMapFilter('busy')"
                                >
                                    Tugas
                                    <span class="map-dir-count">{{ busyMontirs.length }}</span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="map-dir-tab"
                                    :class="{ active: mapFilter === 'offline' }"
                                    :aria-selected="mapFilter === 'offline'"
                                    @click="selectMapFilter('offline')"
                                >
                                    Offline
                                    <span class="map-dir-count">{{ offlineMontirs.length }}</span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="map-dir-tab map-dir-tab--sos"
                                    :class="{ active: mapFilter === 'sos' }"
                                    :aria-selected="mapFilter === 'sos'"
                                    @click="selectMapFilter('sos')"
                                >
                                    SOS
                                    <span class="map-dir-count">{{ activeOrdersCount }}</span>
                                </button>
                            </div>

                            <div class="map-directory-search">
                                <input
                                    v-model="mapSearch"
                                    type="search"
                                    class="admin-input"
                                    placeholder="Cari bengkel, montir, atau SOS..."
                                    aria-label="Cari bengkel, montir, atau SOS"
                                >
                            </div>

                            <div class="map-directory-list">
                                <button
                                    v-for="item in filteredDirectoryItems"
                                    :key="item.key"
                                    type="button"
                                    class="map-dir-item"
                                    :class="{
                                        'map-dir-item--selected': selectedPinKey === item.key,
                                        'map-dir-item--sos': item.kind === 'sos',
                                    }"
                                    :disabled="!item.hasCoords"
                                    @click="focusDirectoryItem(item)"
                                >
                                    <div class="map-dir-item-top">
                                        <span class="map-dir-item-title">{{ item.title }}</span>
                                        <span
                                            class="map-dir-badge"
                                            :class="`map-dir-badge--${item.kind}`"
                                        >
                                            <span class="map-dir-badge-dot" />
                                            {{ item.badgeLabel }}
                                        </span>
                                    </div>
                                    <div class="map-dir-item-sub">{{ item.subtitle }}</div>
                                    <div class="map-dir-item-meta">{{ item.meta }}</div>
                                </button>

                                <div v-if="filteredDirectoryItems.length === 0" class="map-dir-empty">
                                    Tidak ada titik {{ mapFilter === 'all' ? 'sebaran' : mapFilter.toUpperCase() }} yang cocok saat ini.
                                </div>
                            </div>
                        </aside>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>

<style>
.map-section-card {
    background: var(--color-neutral-0);
    border: 1px solid var(--color-neutral-200);
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
    scroll-margin-top: 84px;
}

.map-section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
    flex-wrap: wrap;
    gap: 12px;
}

.map-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.map-theme-toggle {
    display: inline-flex;
    align-items: center;
    background: var(--color-neutral-100, #f1f5f9);
    padding: 3px;
    border-radius: 10px;
    border: 1px solid var(--color-neutral-200, #e2e8f0);
}

.map-theme-btn {
    border: none;
    background: transparent;
    color: var(--color-neutral-600, #475569);
    font-size: 11px;
    font-weight: 700;
    padding: 5px 10px;
    border-radius: 7px;
    cursor: pointer;
    transition: background-color 140ms ease-out, color 140ms ease-out;
}

.map-theme-btn.active {
    background: var(--color-navy, #0b1b33);
    color: #ffffff;
}

.map-drawer-toggle-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
}

.map-drawer-toggle-btn.is-active {
    background: var(--color-navy, #0b1b33);
    border-color: var(--color-navy, #0b1b33);
    color: #ffffff;
}

.map-toggle-count {
    font-size: 10px;
    font-weight: 800;
    padding: 1px 6px;
    border-radius: 999px;
    background: rgba(11, 27, 51, 0.08);
    font-variant-numeric: tabular-nums;
}

.map-drawer-toggle-btn.is-active .map-toggle-count {
    background: rgba(255, 255, 255, 0.2);
    color: #ffffff;
}

.map-full-layout {
    position: relative;
    width: 100%;
}

.map-stage {
    position: relative;
    width: 100%;
    border-radius: 16px;
    overflow: hidden;
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    min-height: 560px;
    background: #eef2f6;
}

.map-stage--dark {
    border-color: #1e293b;
    background: #0b1324;
}

.map-stage .leaflet-tile-pane {
    transition: filter 320ms ease-out;
}

.map-stage--dark .leaflet-tile-pane {
    filter: invert(100%) hue-rotate(180deg) brightness(92%) contrast(90%) saturate(80%);
}

.map-stage--twilight .leaflet-tile-pane {
    filter: brightness(92%) saturate(108%) sepia(14%) hue-rotate(-8deg);
}

.map-stage--dark .leaflet-control-zoom a {
    background-color: #1e293b;
    color: #f8fafc;
    border-color: #334155;
}

.map-stage--dark .leaflet-control-zoom a:hover {
    background-color: #334155;
}

.map-stage--dark .leaflet-control-attribution {
    background-color: rgba(15, 23, 42, 0.78);
    color: #cbd5e1;
}

.map-stage--dark .leaflet-control-attribution a {
    color: #93c5fd;
}

#montir-map {
    height: 560px;
    width: 100%;
    z-index: 10;
    scroll-margin-top: 84px;
}

.map-atmosphere-layer {
    position: absolute;
    inset: 0;
    z-index: 401;
    pointer-events: none;
    transition: background-color 300ms ease-out, opacity 300ms ease-out;
}

.map-stage--twilight .map-atmosphere-layer {
    background: linear-gradient(180deg, rgba(245, 158, 11, 0.09) 0%, rgba(251, 146, 60, 0.04) 100%);
}

.map-stage--cloudy .map-atmosphere-layer {
    background: rgba(148, 163, 184, 0.08);
}

.map-stage--rain .map-atmosphere-layer {
    background-image: repeating-linear-gradient(
        112deg,
        rgba(148, 163, 184, 0.16) 0px,
        rgba(148, 163, 184, 0.16) 1px,
        transparent 1px,
        transparent 22px
    );
    background-size: 48px 48px;
    background-color: rgba(15, 23, 42, 0.08);
    animation: map-rain-fall 1.2s linear infinite;
}

@keyframes map-rain-fall {
    from {
        background-position: 0 0;
    }
    to {
        background-position: -24px 48px;
    }
}

.map-weather-hud {
    position: absolute;
    top: 12px;
    right: 12px;
    z-index: 450;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.94);
    border: 1px solid rgba(226, 232, 240, 0.95);
    color: var(--color-navy, #0b1b33);
    font-size: 12px;
    box-shadow: 0 6px 18px rgba(11, 27, 51, 0.12);
    backdrop-filter: blur(6px);
    transition: right 260ms cubic-bezier(0.22, 1, 0.36, 1);
}

.map-stage--drawer-open .map-weather-hud {
    right: 368px;
}

.map-weather-hud--dark {
    background: rgba(15, 23, 42, 0.9);
    border-color: rgba(51, 65, 85, 0.9);
    color: #f8fafc;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35);
}

.map-weather-icon {
    display: inline-flex;
    align-items: center;
    color: var(--color-brand-red, #e11d2e);
}

.map-weather-hud--dark .map-weather-icon {
    color: #fbbf24;
}

.map-weather-text {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-variant-numeric: tabular-nums;
}

.map-directory {
    display: flex;
    flex-direction: column;
    background: rgba(248, 250, 252, 0.96);
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    border-radius: 14px;
    padding: 12px;
    gap: 10px;
    backdrop-filter: blur(10px);
}

.map-directory--drawer {
    position: absolute;
    top: 12px;
    right: 12px;
    bottom: 12px;
    width: 344px;
    max-width: calc(100% - 24px);
    z-index: 500;
    box-shadow: 0 18px 42px rgba(11, 27, 51, 0.22);
    transform: translateX(calc(100% + 24px));
    opacity: 0;
    pointer-events: none;
    transition: transform 260ms cubic-bezier(0.22, 1, 0.36, 1), opacity 200ms ease-out;
}

.map-directory--drawer.is-open {
    transform: translateX(0);
    opacity: 1;
    pointer-events: auto;
}

.map-drawer-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding-bottom: 6px;
    border-bottom: 1px solid var(--color-neutral-200, #e2e8f0);
}

.map-drawer-title {
    font-size: 13px;
    font-weight: 800;
    color: var(--color-navy, #0b1b33);
}

.map-drawer-subtitle {
    font-size: 11px;
    color: var(--color-neutral-500, #64748b);
}

.map-drawer-close-btn {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    background: #ffffff;
    color: var(--color-neutral-600, #475569);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background-color 140ms ease-out, color 140ms ease-out, border-color 140ms ease-out;
}

.map-drawer-close-btn:hover {
    background: var(--color-neutral-100, #f1f5f9);
    border-color: #cbd5e1;
    color: var(--color-navy, #0b1b33);
}

.map-directory-tabs {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 5px;
    background: var(--color-neutral-100, #f1f5f9);
    padding: 4px;
    border-radius: 11px;
}

.map-dir-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    border: none;
    background: transparent;
    color: var(--color-neutral-600, #475569);
    font-size: 11px;
    font-weight: 700;
    padding: 7px 4px;
    border-radius: 8px;
    cursor: pointer;
    transition: background-color 140ms ease-out, color 140ms ease-out, box-shadow 140ms ease-out;
}

.map-dir-tab.active {
    background: #ffffff;
    color: var(--color-navy, #0b1b33);
    box-shadow: 0 1px 3px rgba(11, 27, 51, 0.1);
}

.map-dir-tab--online.active {
    color: #15803d;
}

.map-dir-tab--sos.active {
    color: #dc2626;
}

.map-dir-count {
    font-size: 10px;
    font-weight: 800;
    padding: 1px 5px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.07);
    font-variant-numeric: tabular-nums;
}

.map-directory-search .admin-input {
    padding: 8px 12px;
    font-size: 12px;
    background: #ffffff;
}

.map-directory-list {
    flex: 1;
    overflow-y: auto;
    overscroll-behavior: contain;
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding-right: 2px;
}

.map-dir-item {
    width: 100%;
    text-align: left;
    background: #ffffff;
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    border-radius: 12px;
    padding: 11px 12px;
    cursor: pointer;
    transition: border-color 140ms ease-out, box-shadow 140ms ease-out, background-color 140ms ease-out;
}

.map-dir-item:hover:not(:disabled) {
    border-color: #94a3b8;
    box-shadow: 0 4px 12px rgba(11, 27, 51, 0.06);
}

.map-dir-item--selected {
    border-color: var(--color-navy, #0b1b33);
    background: #f8fbff;
    box-shadow: 0 0 0 2px rgba(11, 27, 51, 0.1);
}

.map-dir-item--sos.map-dir-item--selected {
    border-color: var(--color-brand-red, #e11d2e);
    background: #fff8f8;
    box-shadow: 0 0 0 2px rgba(225, 29, 46, 0.12);
}

.map-dir-item:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.map-dir-item-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.map-dir-item-title {
    font-size: 13px;
    font-weight: 700;
    color: var(--color-navy, #0b1b33);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.map-dir-item-sub {
    margin-top: 3px;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--color-neutral-600, #475569);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.map-dir-item-meta {
    margin-top: 2px;
    font-size: 11px;
    color: var(--color-neutral-500, #64748b);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.map-dir-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 700;
    flex-shrink: 0;
}

.map-dir-badge-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.map-legend-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px 18px;
    padding: 10px 14px;
    margin-bottom: 14px;
    background: var(--color-neutral-50, #f8fafc);
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    border-radius: 12px;
}

.map-legend-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-size: 12px;
    font-weight: 600;
    color: var(--color-navy, #0b1b33);
}

.map-legend-dot {
    width: 11px;
    height: 11px;
    border-radius: 50%;
    border: 2px solid #ffffff;
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.25);
    flex-shrink: 0;
}

.map-dir-badge--online_idle,
.map-dir-badge--online {
    background: #ecfdf5;
    color: #059669;
    border: 1px solid #a7f3d0;
}

.map-dir-badge--en_route {
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
}

.map-dir-badge--inspecting {
    background: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
}

.map-dir-badge--waiting_payment {
    background: #f5f3ff;
    color: #6d28d9;
    border: 1px solid #ddd6fe;
}

.map-dir-badge--offline {
    background: #f1f5f9;
    color: #64748b;
    border: 1px solid #cbd5e1;
}

.map-dir-badge--sos {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
}

.map-dir-empty {
    padding: 28px 14px;
    text-align: center;
    font-size: 12px;
    color: var(--color-neutral-500, #64748b);
}

.metric-card--interactive {
    text-align: left;
    cursor: pointer;
    font-family: inherit;
    transition: border-color 150ms ease-out, box-shadow 150ms ease-out, transform 150ms ease-out;
}

.metric-card--interactive:hover {
    border-color: #cbd5e1;
    box-shadow: 0 6px 18px rgba(11, 27, 51, 0.06);
}

.custom-div-icon {
    background: transparent !important;
    border: none !important;
}

.leaflet-popup-content-wrapper {
    border-radius: 12px;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.14);
    padding: 4px;
}

.period-btn {
    padding: 6px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    border: none;
    cursor: pointer;
    background: transparent;
    color: var(--color-neutral-600);
    transition: background-color 0.15s ease, color 0.15s ease;
}

.period-btn.active {
    background-color: var(--color-navy);
    color: #ffffff;
}

.period-btn:hover:not(.active) {
    background-color: var(--color-neutral-100);
    color: var(--color-navy);
}

.sos-marker-wrap {
    position: relative;
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: visible;
}

.sos-marker-ring {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background-color: rgba(225, 29, 46, 0.34);
    animation: sos-radar 1.6s cubic-bezier(0, 0, 0.2, 1) infinite;
}

.sos-marker-core {
    position: relative;
    z-index: 2;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background-color: #e11d2e;
    border: 2.5px solid #ffffff;
    color: #ffffff;
    font-size: 9px;
    font-weight: 800;
    line-height: 1;
    letter-spacing: 0.02em;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 12px rgba(225, 29, 46, 0.45);
    box-sizing: border-box;
}

.map-refresh-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
}

.map-refresh-btn:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.spin-icon {
    animation: map-spin 0.8s linear infinite;
}

@keyframes sos-radar {
    0% {
        transform: scale(0.8);
        opacity: 0.9;
    }
    100% {
        transform: scale(1.7);
        opacity: 0;
    }
}

@keyframes map-spin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

@media (max-width: 1024px) {
    .map-stage,
    #montir-map {
        min-height: 440px;
        height: 440px;
    }

    .map-stage--drawer-open .map-weather-hud {
        right: 12px;
    }

    .map-directory--drawer {
        width: min(330px, calc(100% - 24px));
    }
}

@media (prefers-reduced-motion: reduce) {
    .map-stage--rain .map-atmosphere-layer,
    .sos-marker-ring {
        animation: none;
    }

    .map-directory--drawer,
    .map-weather-hud {
        transition: none;
    }
}
</style>
