// Mengambil JSON dari rute Laravel (sesi dan CSRF mengikuti halaman yang sedang dibuka)
export async function getJson(url, signal) {
    const response = await fetch(url, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal,
    });

    if (!response.ok) throw new Error(String(response.status));

    return response.json();
}
