import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { locationRoutes } from '@/features/locations/routes';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { getJson } from '@/lib/http';
import { SpinnerIcon, TrashIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const EMPTY_PAGE = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 10 } };

export function LocationEmployeesDialog({ location, open, onOpenChange }) {
    const locationId = location?.id;

    // Karyawan yang sudah ditempatkan
    const [members, setMembers] = useState(EMPTY_PAGE);
    const [memberQuery, setMemberQuery] = useState('');
    const [page, setPage] = useState(1);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [reload, setReload] = useState(0);

    // Calon yang akan ditambahkan
    const [candidateQuery, setCandidateQuery] = useState('');
    const [candidates, setCandidates] = useState([]);
    const [picked, setPicked] = useState(() => new Map());
    const [adding, setAdding] = useState(false);

    const [error, setError] = useState('');
    const [confirmId, setConfirmId] = useState(null);
    const [removing, setRemoving] = useState(false);

    const debouncedMember = useDebouncedValue(memberQuery);
    const debouncedCandidate = useDebouncedValue(candidateQuery);

    // Setiap dialog dibuka: mulai dari keadaan bersih
    useEffect(() => {
        if (!open) return;

        setMemberQuery('');
        setCandidateQuery('');
        setPage(1);
        setPicked(new Map());
        setError('');
        setConfirmId(null);
        setMembers(EMPTY_PAGE);
    }, [open, locationId]);

    useEffect(() => {
        if (!open || !locationId) return;

        const controller = new AbortController();
        const params = new URLSearchParams({ page: String(page) });
        if (debouncedMember.trim() !== '') params.set('search', debouncedMember.trim());

        setLoading(true);
        setLoadError('');

        getJson(`${locationRoutes.employees(locationId)}?${params}`, controller.signal)
            .then((result) => {
                // Halaman terakhir ikut habis setelah ada yang dikeluarkan: mundur satu halaman
                if (result.data.length === 0 && page > 1) {
                    setPage((current) => current - 1);
                    return;
                }

                setMembers(result);
                setLoading(false);
            })
            .catch((e) => {
                if (e.name === 'AbortError') return;

                setLoadError('Daftar karyawan gagal dimuat. Tutup dialog lalu coba lagi.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, locationId, debouncedMember, page, reload]);

    useEffect(() => {
        if (!open || !locationId) return;

        const controller = new AbortController();
        const params = new URLSearchParams();
        if (debouncedCandidate.trim() !== '') params.set('q', debouncedCandidate.trim());

        getJson(`${locationRoutes.candidates(locationId)}?${params}`, controller.signal)
            .then((result) => setCandidates(result.data))
            .catch((e) => {
                if (e.name !== 'AbortError') setCandidates([]);
            });

        return () => controller.abort();
    }, [open, locationId, debouncedCandidate, reload]);

    if (!location) return null;

    const togglePick = (employee, checked) =>
        setPicked((current) => {
            const next = new Map(current);

            if (checked) next.set(employee.id, employee);
            else next.delete(employee.id);

            return next;
        });

    const add = () =>
        router.post(
            locationRoutes.employees(locationId),
            { employee_ids: [...picked.keys()] },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setAdding(true);
                    setError('');
                },
                onFinish: () => setAdding(false),
                onError: (errors) => setError(Object.values(errors)[0] ?? 'Terjadi kesalahan. Coba lagi.'),
                onSuccess: () => {
                    setPicked(new Map());
                    setReload((n) => n + 1);
                },
            },
        );

    const remove = (employee) =>
        router.delete(locationRoutes.removeEmployee(locationId, employee.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setRemoving(true);
                setError('');
            },
            onFinish: () => setRemoving(false),
            onError: (errors) => setError(Object.values(errors)[0] ?? 'Terjadi kesalahan. Coba lagi.'),
            onSuccess: () => {
                setConfirmId(null);
                setReload((n) => n + 1);
            },
        });

    const { meta } = members;
    const offset = (meta.current_page - 1) * (meta.per_page ?? 10);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Daftar Karyawan</DialogTitle>
                    <DialogDescription>
                        {location.name}.{' '}
                        {location.gps_mode === 'fleksibel'
                            ? 'Karyawan di kantor Fleksibel boleh absen dari mana saja.'
                            : `Karyawan di kantor ini harus berada dalam radius ${location.radius_m} meter saat absen.`}{' '}
                        Satu karyawan boleh ditempatkan di beberapa kantor.
                    </DialogDescription>
                </DialogHeader>

                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}

                {/* Tambah karyawan */}
                <div className="grid gap-2">
                    <Label htmlFor="candidate-search">Nama karyawan</Label>
                    <div className="flex gap-2">
                        <Input
                            id="candidate-search"
                            value={candidateQuery}
                            onChange={(e) => setCandidateQuery(e.target.value)}
                            placeholder="Cari karyawan untuk ditambahkan..."
                        />
                        <Button type="button" onClick={add} disabled={picked.size === 0 || adding}>
                            {adding && <SpinnerIcon className="animate-spin" />}
                            Tambah{picked.size > 0 ? ` (${picked.size})` : ''}
                        </Button>
                    </div>

                    <div className="max-h-44 divide-y overflow-y-auto rounded-lg border">
                        {candidates.length === 0 ? (
                            <p className="p-4 text-center text-sm text-muted-foreground">
                                {candidateQuery.trim() === ''
                                    ? 'Semua karyawan aktif sudah ditempatkan di kantor ini.'
                                    : 'Tidak ada karyawan yang cocok.'}
                            </p>
                        ) : (
                            candidates.map((employee) => (
                                <div key={employee.id} className="flex items-center gap-3 px-3 py-2">
                                    <Checkbox
                                        id={`candidate-${employee.id}`}
                                        checked={picked.has(employee.id)}
                                        onCheckedChange={(checked) => togglePick(employee, checked === true)}
                                    />
                                    <Label htmlFor={`candidate-${employee.id}`} className="min-w-0 flex-1 cursor-pointer font-normal">
                                        <span className="block truncate font-medium">{employee.full_name}</span>
                                        <span className="block truncate text-xs text-muted-foreground">
                                            {employee.employee_code} · {employee.category_label}
                                        </span>
                                    </Label>
                                </div>
                            ))
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Hanya karyawan aktif yang belum ada di kantor ini. Menampilkan maksimal 20 hasil, ketik untuk mempersempit.
                    </p>
                </div>

                {/* Daftar karyawan di kantor ini */}
                <div className="grid gap-2">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm font-medium">Ditempatkan di kantor ini ({meta.total})</p>
                        <Input
                            value={memberQuery}
                            onChange={(e) => {
                                setMemberQuery(e.target.value);
                                setPage(1);
                            }}
                            placeholder="Cari..."
                            className="w-48"
                            aria-label="Cari karyawan di kantor ini"
                        />
                    </div>

                    <div className={cn('rounded-lg border', loading && 'opacity-60')}>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-12 text-center">No</TableHead>
                                    <TableHead>Karyawan</TableHead>
                                    <TableHead className="text-right">Aksi</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {loadError ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="h-20 text-center text-destructive">
                                            {loadError}
                                        </TableCell>
                                    </TableRow>
                                ) : members.data.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="h-20 text-center text-muted-foreground">
                                            {loading
                                                ? 'Memuat...'
                                                : debouncedMember.trim() !== ''
                                                  ? 'Tidak ada karyawan yang cocok.'
                                                  : 'Belum ada karyawan yang ditempatkan di kantor ini.'}
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    members.data.map((employee, index) => (
                                        <TableRow key={employee.id}>
                                            <TableCell className="text-center tabular-nums">{offset + index + 1}</TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-medium">{employee.full_name}</span>
                                                    {!employee.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {employee.employee_code} · {employee.category_label}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end">
                                                    {confirmId === employee.id ? (
                                                        <div className="flex items-center gap-1">
                                                            <span className="hidden text-xs text-muted-foreground sm:inline">Keluarkan?</span>
                                                            <Button
                                                                size="sm"
                                                                variant="destructive"
                                                                disabled={removing}
                                                                onClick={() => remove(employee)}
                                                            >
                                                                {removing && <SpinnerIcon className="animate-spin" />}
                                                                Ya
                                                            </Button>
                                                            <Button size="sm" variant="outline" disabled={removing} onClick={() => setConfirmId(null)}>
                                                                Batal
                                                            </Button>
                                                        </div>
                                                    ) : (
                                                        <IconButton
                                                            label="Keluarkan dari kantor"
                                                            icon={TrashIcon}
                                                            iconClassName="text-destructive"
                                                            onClick={() => setConfirmId(employee.id)}
                                                        />
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </div>

                    {meta.last_page > 1 && (
                        <div className="flex items-center justify-between">
                            <span className="text-sm text-muted-foreground">
                                Halaman {meta.current_page} dari {meta.last_page}
                            </span>
                            <div className="flex gap-2">
                                <Button size="sm" variant="outline" disabled={meta.current_page <= 1} onClick={() => setPage((p) => p - 1)}>
                                    Sebelumnya
                                </Button>
                                <Button size="sm" variant="outline" disabled={meta.current_page >= meta.last_page} onClick={() => setPage((p) => p + 1)}>
                                    Berikutnya
                                </Button>
                            </div>
                        </div>
                    )}
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
