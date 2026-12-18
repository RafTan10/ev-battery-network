'use strict';

const box = document.getElementById('pin-map');
const message = document.getElementById('pin-message');
const latitude = document.querySelector('[name="latitude"]');
const longitude = document.querySelector('[name="longitude"]');

function readPoint() {
    if (!latitude.validity.valid || !longitude.validity.valid) return null;
    return {lat: latitude.valueAsNumber, lng: longitude.valueAsNumber};
}

function manualEntry() {
    box.hidden = true;
    message.textContent = 'Google Maps unavailable. Enter the coordinates manually.';
}

window.initProfileMap = () => {
    try {
        box.hidden = false;
        const point = readPoint();
        const map = new google.maps.Map(box, {
            center: point || {lat: 23.776, lng: 90.37}, zoom: 15,
            mapId: box.dataset.mapId || 'DEMO_MAP_ID',
            mapTypeControl: false, streetViewControl: false, clickableIcons: false
        });
        const pin = new google.maps.marker.AdvancedMarkerElement({map, position: point, title: 'Shop location'});
        message.textContent = 'Click the map to move the shop pin, or enter coordinates above.';
        map.addListener('click', event => {
            if (!event.latLng) return;
            latitude.value = event.latLng.lat().toFixed(6);
            longitude.value = event.latLng.lng().toFixed(6);
            pin.position = readPoint();
        });
        for (const input of [latitude, longitude]) {
            input.addEventListener('change', () => {
                const next = readPoint();
                pin.position = next;
                if (next) map.panTo(next);
            });
        }
        map.addListener('mapcapabilities_changed', () => {
            if (map.getMapCapabilities().isAdvancedMarkersAvailable === false) manualEntry();
        });
    } catch {
        manualEntry();
    }
};

if (box.dataset.key) {
    window.gm_authFailure = manualEntry;
    const script = document.createElement('script');
    script.async = true;
    script.onerror = manualEntry;
    script.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({
        key: box.dataset.key, loading: 'async', libraries: 'marker', callback: 'initProfileMap'
    });
    document.head.append(script);
}
