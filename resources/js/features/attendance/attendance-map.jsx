import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect } from 'react';
import { Circle, MapContainer, Marker, Popup, TileLayer, useMap } from 'react-leaflet';

const pin = (color) =>
    L.divIcon({
        className: '',
        html: `<svg width="26" height="36" viewBox="0 0 26 36" xmlns="http://www.w3.org/2000/svg"><path d="M13 0C5.8 0 0 5.8 0 13c0 9.7 13 23 13 23s13-13.3 13-23C26 5.8 20.2 0 13 0z" fill="${color}" stroke="#fff" stroke-width="2"/><circle cx="13" cy="13" r="5" fill="#fff"/></svg>`,
        iconSize: [26, 36],
        iconAnchor: [13, 36],
        popupAnchor: [0, -30],
    });

const IN_ICON = pin('#2563eb');
const OUT_ICON = pin('#dc2626');

function Fit({ points }) {
    const map = useMap();
    const key = JSON.stringify(points);

    useEffect(() => {
        if (points.length === 1) map.setView(points[0], 17);
        else if (points.length > 1) map.fitBounds(points, { padding: [30, 30], maxZoom: 18 });
    }, [key]);

    return null;
}

const describe = (label, point) => `${label}${point.distance_m != null ? ` • ${String(point.distance_m).replace('.', ',')} m dari titik kantor` : ''}`;

// office: { latitude, longitude, radius_m } (kosong untuk kantor Fleksibel); checkIn dan checkOut: titik absen
export default function AttendanceMap({ office, checkIn, checkOut }) {
    const hasOffice = office?.latitude != null;
    const points = [checkIn, checkOut, hasOffice ? office : null].filter(Boolean).map((p) => [p.latitude, p.longitude]);

    return (
        <MapContainer center={points[0]} zoom={17} scrollWheelZoom={false} className="h-52 w-full rounded-md">
            <TileLayer attribution="&copy; OpenStreetMap" url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
            {hasOffice && <Circle center={[office.latitude, office.longitude]} radius={office.radius_m} pathOptions={{ color: '#0d9488', weight: 1, fillOpacity: 0.08 }} />}
            {checkIn && (
                <Marker position={[checkIn.latitude, checkIn.longitude]} icon={IN_ICON}>
                    <Popup>{describe('Masuk', checkIn)}</Popup>
                </Marker>
            )}
            {checkOut && (
                <Marker position={[checkOut.latitude, checkOut.longitude]} icon={OUT_ICON}>
                    <Popup>{describe('Pulang', checkOut)}</Popup>
                </Marker>
            )}
            <Fit points={points} />
        </MapContainer>
    );
}
