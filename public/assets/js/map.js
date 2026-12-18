'use strict';

const byId = id => document.getElementById(id);
const mapBox = byId('map');
const overview = byId('overview');
const list = byId('shop-list');
const filters = byId('filters');
const toggleFilters = byId('toggle-filters');
let searchTimer;
let requestedPoint = null;
let requestedLabel = 'Dhaka, Bangladesh';
const locate = byId('locate');
const choose = byId('choose');
const form = byId('coordinates');
const dhaka = { lat: 23.776, lng: 90.37 };

let map = null;
let shops = [];
let origin = null;
let selectedId = null;
let picking = false;
let markers = [];
let locationMarker = null;
let requestNumber = 0;
let locationAttempt = 0;
let locationError = '';

function icon(shop) {
    const image = document.createElement('img');
    image.src = shop.type === 'Official' ? '/assets/images/official.svg' : '/assets/images/local.svg';
    image.alt = '';
    return image;
}

function renderList() {
    list.replaceChildren();
    byId('empty').hidden = shops.length !== 0;
    byId('count').textContent = shops.length + (shops.length === 1 ? ' verified shop' : ' verified shops');
    byId('order').textContent = origin ? 'Nearest first' : '';
    for (const shop of shops) {
        const item = document.createElement('li');
        const row = document.createElement('button');
        row.className = 'shop-row';
        row.id = 'shop-' + shop.id;
        row.setAttribute('aria-pressed', 'false');
        const info = document.createElement('span');
        const name = document.createElement('strong');
        name.textContent = shop.name;
        const meta = document.createElement('span');
        meta.textContent = shop.area + ' · ' + shop.type;
        info.append(name, meta);
        row.append(icon(shop), info);
        if (shop.distance_km !== null) {
            const distance = document.createElement('span');
            distance.className = 'distance';
            distance.textContent = shop.distance_km.toFixed(2) + ' km';
            row.append(distance);
        }
        row.addEventListener('click', () => selectShop(shop, false));
        // #5: a separate link beside the selection button, never inside it.
        const details = document.createElement('a');
        details.className = 'details-link';
        details.href = '/shop.php?id=' + encodeURIComponent(shop.id);
        details.textContent = 'View details';
        details.setAttribute('aria-label', 'View details for ' + shop.name);
        item.className = 'shop-item';
        item.append(row, details);
        list.append(item);
    }
    list.scrollTop = 0;
}

// Both directions use the database ID, never the position in the sorted list.
function selectShop(shop, fromMarker) {
    selectedId = shop.id;
    for (const row of list.querySelectorAll('button')) {
        row.setAttribute('aria-pressed', String(row.id === 'shop-' + selectedId));
    }
    highlightMarkers();
    // Keep a selected building and its label visible even near the map edge.
    if (map) map.panTo({lat: shop.lat, lng: shop.lng});
    if (fromMarker) {
        byId('shop-' + selectedId).scrollIntoView({block: 'nearest'});
    } else {
        mapBox.parentElement.scrollIntoView({block: 'nearest'});
    }
}

function highlightMarkers() {
    for (const {shop, pin, marker} of markers) {
        const selected = shop.id === selectedId;
        pin.classList.toggle('selected', selected);
        if (marker) marker.zIndex = selected ? 10 : 1;
    }
}

function renderMarkers() {
    for (const entry of markers) {
        if (entry.marker) entry.marker.map = null;
    }
    markers = [];
    overview.replaceChildren();
    if (locationMarker) locationMarker.map = null;
    if (!map && overview.hidden) return;

    for (const shop of shops) {
        const pin = document.createElement(map ? 'div' : 'button');
        pin.className = 'shop-pin';
        pin.title = shop.name + ' · ' + shop.type;
        const label = document.createElement('span');
        label.textContent = shop.name;
        pin.append(icon(shop), label);
        let marker = null;
        if (map) {
            marker = new google.maps.marker.AdvancedMarkerElement({
                map, position: {lat: shop.lat, lng: shop.lng},
                title: pin.title, gmpClickable: true
            });
            marker.append(pin);
            marker.addEventListener('gmp-click', () => selectShop(shop, true));
        } else {
            // Approximate placement on the local illustration, never used for distances.
            pin.style.left = (44 + (shop.lng - dhaka.lng) * 890) + '%';
            pin.style.top = (49 - (shop.lat - dhaka.lat) * 840) + '%';
            pin.setAttribute('aria-label', pin.title);
            pin.addEventListener('click', () => selectShop(shop, true));
            overview.append(pin);
        }
        markers.push({shop, pin, marker});
    }
    highlightMarkers();

    if (map && origin) {
        const dot = document.createElement('div');
        dot.className = 'origin-dot';
        locationMarker = new google.maps.marker.AdvancedMarkerElement({
            map, position: origin, title: 'Distance origin', anchorTop: '-50%', zIndex: 0
        });
        locationMarker.append(dot);
    }
}

function refreshMap() {
    try {
        renderMarkers();
    } catch {
        showOverview();
    }
}

// Only apply a location once the matching response arrives.
async function loadShops(point = null, description = 'Dhaka, Bangladesh', moveMap = true) {
    requestedPoint = point;
    requestedLabel = description;
    const request = ++requestNumber;
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(filters)) {
        if (value.trim()) params.set(key, value.trim());
    }
    if (point) {
        params.set('lat', point.lat);
        params.set('lng', point.lng);
    }
    byId('retry').hidden = true;
    list.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch('/shops.php?' + params);
        if (!response.ok) throw new Error('Request failed');
        const data = await response.json();
        if (request !== requestNumber) return;
        shops = data.shops;
        const changedOrigin = point !== origin;
        origin = point;
        selectedId = null;
        byId('origin').textContent = description;
        byId('clear').hidden = !point;
        renderList();
        refreshMap();
        if (map && (moveMap || changedOrigin)) {
            map.panTo(point || dhaka);
            if (!point) map.setZoom(initialZoom());
        }
    } catch {
        if (request !== requestNumber) return;
        byId('count').textContent = 'Could not load shops';
        byId('order').textContent = '';
        byId('retry').hidden = false;
        byId('retry').onclick = () => loadShops(point, description);
    } finally {
        if (request === requestNumber) list.removeAttribute('aria-busy');
    }
}

function updateFilters() {
    clearTimeout(searchTimer);
    const active = [...filters.querySelectorAll('select')].filter(field => field.value).length;
    toggleFilters.textContent = active ? 'Filters (' + active + ')' : 'Filters';
    loadShops(requestedPoint, requestedLabel, false);
}

toggleFilters.addEventListener('click', () => {
    const choices = byId('choices');
    choices.hidden = !choices.hidden;
    toggleFilters.setAttribute('aria-expanded', String(!choices.hidden));
});
filters.elements.q.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(updateFilters, 220);
});
filters.addEventListener('change', event => {
    if (event.target.tagName === 'SELECT') updateFilters();
});
filters.addEventListener('submit', event => {
    event.preventDefault();
    updateFilters();
});
filters.addEventListener('reset', () => setTimeout(updateFilters, 0));

function showLocationError() {
    if (!locationError) return;
    const hint = map ? ' Choose Pick on map.' : ' Enter coordinates instead.';
    byId('notice').textContent = locationError + (choose.disabled ? '' : hint);
}

function setPicking(active) {
    picking = active;
    choose.setAttribute('aria-pressed', String(active));
    choose.textContent = active ? 'Cancel' : (map ? 'Pick on map' : 'Enter coordinates');
    form.hidden = !active || !!map;
    byId('notice').textContent = active && map ? 'Click or tap a point on the map.' : '';
    if (map) map.setOptions({draggableCursor: active ? 'crosshair' : null});
}

function cancelLocation() {
    locationAttempt++;
    locationError = '';
    locate.disabled = false;
    setPicking(false);
}

choose.addEventListener('click', () => {
    const start = !picking;
    cancelLocation();
    setPicking(start);
    if (start && !map) form.elements.lat.focus();
});

form.addEventListener('submit', event => {
    event.preventDefault();
    cancelLocation();
    loadShops({lat: form.elements.lat.valueAsNumber, lng: form.elements.lng.valueAsNumber}, 'Selected coordinates');
});

byId('clear').addEventListener('click', () => {
    cancelLocation();
    form.reset();
    loadShops();
});

locate.addEventListener('click', () => {
    cancelLocation();
    const attempt = locationAttempt;
    locate.disabled = true;
    byId('notice').textContent = 'Finding your location…';

    function failed(error) {
        if (attempt !== locationAttempt) return;
        locate.disabled = false;
        locationError = error.code === 1 ? 'Location access denied.' : 'Location unavailable.';
        showLocationError();
    }

    if (!navigator.geolocation) return failed({});
    navigator.geolocation.getCurrentPosition(position => {
        if (attempt !== locationAttempt) return;
        cancelLocation();
        loadShops({lat: position.coords.latitude, lng: position.coords.longitude}, 'Your location');
    }, failed, {timeout: 10000});
});

function initialZoom() {
    return mapBox.clientHeight < 570 ? 12 : 13;
}

function showOverview() {
    map = null;
    mapBox.hidden = true;
    overview.hidden = false;
    byId('map-status').hidden = false;
    byId('map-status').textContent = 'Google Maps unavailable · Illustrated overview';
    // Map loading and browser permission requests can finish in either order.
    if (!locate.disabled) setPicking(picking);
    else choose.textContent = 'Enter coordinates';
    showLocationError();
    renderMarkers();
}

function startMap() {
    if (!mapBox.dataset.key) return showOverview();
    choose.disabled = true;
    const timeout = setTimeout(failed, 15000);
    function failed() {
        clearTimeout(timeout);
        choose.disabled = false;
        showOverview();
    }
    window.gm_authFailure = failed;
    window.initShopMap = () => {
        if (!overview.hidden || map) return;
        clearTimeout(timeout);
        try {
            map = new google.maps.Map(mapBox, {
                center: origin || dhaka, zoom: initialZoom(),
                mapId: mapBox.dataset.mapId || 'DEMO_MAP_ID',
                mapTypeControl: false, streetViewControl: false, clickableIcons: false
            });
            map.addListener('click', event => {
                if (!picking || !event.latLng) return;
                cancelLocation();
                loadShops(event.latLng.toJSON(), 'Selected map point');
            });
            map.addListener('mapcapabilities_changed', () => {
                if (map && map.getMapCapabilities().isAdvancedMarkersAvailable === false) {
                    failed();
                }
            });
            byId('map-status').hidden = true;
            choose.disabled = false;
            choose.textContent = 'Pick on map';
            showLocationError();
            renderMarkers();
        } catch {
            failed();
        }
    };
    const script = document.createElement('script');
    script.async = true;
    script.onerror = failed;
    script.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({
        key: mapBox.dataset.key, loading: 'async', libraries: 'marker', callback: 'initShopMap'
    });
    document.head.append(script);
}

loadShops();
startMap();
