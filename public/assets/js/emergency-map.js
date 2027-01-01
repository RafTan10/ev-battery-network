'use strict';

// #8 Location for an emergency request: the browser's location, a pin on
// the Google map (the project's existing Maps key), or typed coordinates
// when no key is set or the map cannot load.
(() => {
    const form = document.getElementById('emergency-form');
    if (!form) return;
    const box = document.getElementById('pin-map');
    const lat = document.getElementById('latitude');
    const lng = document.getElementById('longitude');
    const status = document.getElementById('location-status');
    const dhaka = { lat: 23.776, lng: 90.37 };
    let map = null;
    let marker = null;

    // Show only the battery or the bike choice, matching the request type.
    const showType = () => {
        const type = form.querySelector('input[name="request_type"]:checked').value;
        for (const label of form.querySelectorAll('label[data-for]')) {
            label.hidden = label.dataset.for !== type;
        }
    };
    for (const radio of form.querySelectorAll('input[name="request_type"]')) radio.addEventListener('change', showType);
    showType();

    const setPoint = (point, message) => {
        lat.value = point.lat.toFixed(6);
        lng.value = point.lng.toFixed(6);
        status.textContent = message;
        if (map) {
            if (!marker) marker = new google.maps.marker.AdvancedMarkerElement({ map, title: 'Your location' });
            marker.position = point;
            map.panTo(point);
        }
    };

    document.getElementById('use-location').addEventListener('click', () => {
        if (!navigator.geolocation) {
            status.textContent = 'This browser cannot share a location. Drop a pin or type coordinates.';
            return;
        }
        status.textContent = 'Finding your location…';
        navigator.geolocation.getCurrentPosition(
            position => setPoint({ lat: position.coords.latitude, lng: position.coords.longitude }, 'Location shared. You can move the pin if needed.'),
            () => { status.textContent = 'Location was not shared. Drop a pin on the map or type coordinates.'; },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    });

    const noMap = message => {
        box.hidden = true;
        status.textContent = message;
    };
    if (!box.dataset.key) {
        noMap('The map is not configured. Use your location or type the coordinates below.');
        return;
    }
    const timeout = setTimeout(() => noMap('The map could not load. Use your location or type the coordinates below.'), 15000);
    window.gm_authFailure = () => noMap('The map could not load. Use your location or type the coordinates below.');
    window.initEmergencyMap = () => {
        clearTimeout(timeout);
        const start = lat.value && lng.value ? { lat: Number(lat.value), lng: Number(lng.value) } : dhaka;
        map = new google.maps.Map(box, {
            center: start, zoom: 13, mapId: box.dataset.mapId || 'DEMO_MAP_ID',
            mapTypeControl: false, streetViewControl: false, clickableIcons: false
        });
        if (lat.value && lng.value) setPoint(start, 'Pin placed.');
        map.addListener('click', event => {
            if (event.latLng) setPoint(event.latLng.toJSON(), 'Pin dropped.');
        });
    };
    const script = document.createElement('script');
    script.async = true;
    script.onerror = () => noMap('The map could not load. Use your location or type the coordinates below.');
    script.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({
        key: box.dataset.key, loading: 'async', libraries: 'marker', callback: 'initEmergencyMap'
    });
    document.head.append(script);
})();
