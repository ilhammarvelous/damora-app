import { useEffect, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { EmployeeAvatar } from '@/features/employees/employee-avatar';
import { employeeRoutes } from '@/features/employees/routes';
import { formatDate } from '@/lib/format';
import { getJson } from '@/lib/http';
import {
    BriefcaseIcon,
    BuildingIcon,
    ClockIcon,
    CoffeeIcon,
    ExternalLinkIcon,
    HomeIcon,
    MapPinIcon,
    MoonIcon,
    PhoneIcon,
    RosterIcon,
} from '@/lib/icons';

function TabButton({ active, onClick, icon: Icon, label, badge }) {
    return (
        <Button type="button" variant={active ? 'default' : 'outline'} onClick={onClick} className="gap-2">
            <Icon className="size-4" />
            {label}
            {badge !== undefined && <Badge variant={active ? 'secondary' : 'outline'}>{badge}</Badge>}
        </Button>
    );
}

function Empty({ icon: Icon, title, text }) {
    return (
        <div className="rounded-lg border p-8 text-center">
            <Icon className="mx-auto mb-2 size-10 text-muted-foreground" />
            <p className="font-semibold">{title}</p>
            <p className="text-sm text-muted-foreground">{text}</p>
        </div>
    );
}

function LocationCard({ location }) {
    const flexible = location.gps_mode === 'fleksibel';

    return (
        <div className="grid gap-3 rounded-lg border p-4">
            <div className="flex items-start gap-3">
                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted">
                    {flexible ? <HomeIcon className="size-5" /> : <BuildingIcon className="size-5" />}
                </div>
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <h4 className="font-semibold">{location.name}</h4>
                        {!location.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                    </div>
                    {flexible ? (
                        <p className="text-sm text-muted-foreground">Fleksibel: boleh absen dari mana saja.</p>
                    ) : (
                        <>
                            {location.address && (
                                <p className="mt-1 flex gap-1.5 text-sm text-muted-foreground">
                                    <MapPinIcon className="mt-0.5 size-4 shrink-0 text-destructive" />
                                    {location.address}
                                </p>
                            )}
                            {location.landmark && <p className="mt-1 text-sm text-muted-foreground">Patokan: {location.landmark}</p>}
                        </>
                    )}
                </div>
            </div>

            {!flexible && (
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="outline">Radius: {location.radius_m} m</Badge>
                    {location.maps_url && (
                        <Button asChild size="sm" variant="outline">
                            <a href={location.maps_url} target="_blank" rel="noopener noreferrer">
                                <ExternalLinkIcon />
                                Buka Google Maps
                            </a>
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}

function OfficeSchedule({ schedule, regular }) {
    if (schedule?.type !== 'office' || !regular) {
        return (
            <Empty
                icon={ClockIcon}
                title="Tidak Ada Jadwal Office"
                text={schedule ? 'Karyawan ini memakai jam kerja Shift.' : 'Karyawan belum punya jam kerja. Pilih di data karyawan atau lewat Jam Kerja.'}
            />
        );
    }

    return (
        <div className="grid gap-3 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p className="text-xs font-semibold uppercase text-muted-foreground">Master jadwal office</p>
                    <h4 className="text-lg font-bold uppercase">{regular.name}</h4>
                </div>
                <Badge>{regular.work_days} Hari Kerja / Minggu</Badge>
            </div>

            <div className="overflow-x-auto rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Hari</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Jam Kerja</TableHead>
                            <TableHead>Jam Istirahat</TableHead>
                            <TableHead>Toleransi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {regular.days.map((day) => (
                            <TableRow key={day.weekday}>
                                <TableCell className="font-medium">{day.name}</TableCell>
                                <TableCell>
                                    <Badge variant={day.is_work_day ? 'secondary' : 'outline'}>{day.is_work_day ? 'Hari Kerja' : 'Libur'}</Badge>
                                </TableCell>
                                {day.is_work_day ? (
                                    <>
                                        <TableCell className="whitespace-nowrap font-semibold tabular-nums">
                                            <span className="inline-flex items-center gap-1.5">
                                                <ClockIcon className="size-4" />
                                                {day.start_time} - {day.end_time}
                                                {day.crosses_midnight && <MoonIcon className="size-3.5" aria-label="Melewati tengah malam" />}
                                            </span>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap tabular-nums">
                                            {day.break_start_time ? (
                                                <span className="inline-flex items-center gap-1.5">
                                                    <CoffeeIcon className="size-4" />
                                                    {day.break_start_time} - {day.break_end_time}
                                                </span>
                                            ) : (
                                                '-'
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap text-xs text-muted-foreground">
                                            Awal: {day.check_in_open_minutes}m | Telat: {day.late_tolerance_minutes}m
                                        </TableCell>
                                    </>
                                ) : (
                                    <>
                                        <TableCell className="text-muted-foreground">-</TableCell>
                                        <TableCell className="text-muted-foreground">-</TableCell>
                                        <TableCell className="text-muted-foreground">-</TableCell>
                                    </>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}

function ShiftSchedule({ schedule, shifts }) {
    if (schedule?.type !== 'shift') {
        return (
            <Empty
                icon={RosterIcon}
                title="Tidak Ada Jadwal Shift"
                text={schedule ? 'Karyawan ini memakai jam kerja Office.' : 'Karyawan belum punya jam kerja.'}
            />
        );
    }

    if (shifts.length === 0) {
        return <Empty icon={RosterIcon} title="Belum Ada Jadwal Shift" text="Belum ada jadwal shift yang disetujui dari hari ini ke depan. Buat lewat menu Jadwal Kerja." />;
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Tanggal</TableHead>
                        <TableHead>Shift</TableHead>
                        <TableHead>Jam Kerja</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {shifts.map((shift) => (
                        <TableRow key={shift.date}>
                            <TableCell className="whitespace-nowrap font-medium">{formatDate(shift.date)}</TableCell>
                            <TableCell>{shift.is_off ? <Badge variant="outline">Libur (Off)</Badge> : shift.name}</TableCell>
                            <TableCell className="whitespace-nowrap tabular-nums">{shift.is_off ? '-' : `${shift.start_time} - ${shift.end_time}`}</TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

export function EmployeeScheduleDialog({ employee, open, onOpenChange }) {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [tab, setTab] = useState('locations');

    useEffect(() => {
        if (!open || !employee) return;

        const controller = new AbortController();
        setData(null);
        setError('');
        setTab('locations');
        setLoading(true);

        getJson(employeeRoutes.schedule(employee.id), controller.signal)
            .then((result) => {
                setData(result);
                setLoading(false);
            })
            .catch((e) => {
                if (e.name === 'AbortError') return;

                setError('Jadwal gagal dimuat. Tutup dialog lalu coba lagi.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, employee?.id]);

    if (!employee) return null;

    const schedule = data?.schedule;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Jadwal Kerja & Kantor</DialogTitle>
                    <DialogDescription>Informasi detail lokasi kantor dan jadwal kerja karyawan.</DialogDescription>
                </DialogHeader>

                {error ? (
                    <p role="alert" className="py-8 text-center text-destructive">
                        {error}
                    </p>
                ) : loading || !data ? (
                    <div className="grid gap-3">
                        <Skeleton className="h-24 w-full" />
                        <Skeleton className="h-40 w-full" />
                    </div>
                ) : (
                    <div className="grid gap-4">
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4">
                            <div className="flex items-center gap-4">
                                <EmployeeAvatar employee={data.employee} className="size-16" />
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h3 className="text-lg font-bold">{data.employee.full_name}</h3>
                                        <Badge variant="outline">ID: {data.employee.employee_code}</Badge>
                                    </div>
                                    <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                                        <span className="inline-flex items-center gap-1.5">
                                            <BriefcaseIcon className="size-4" />
                                            {data.employee.position_name ?? '-'}
                                        </span>
                                        <span>{data.employee.department_name ?? '-'}</span>
                                        <span className="inline-flex items-center gap-1.5">
                                            <PhoneIcon className="size-4" />
                                            {data.employee.phone ?? '-'}
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <Badge className="uppercase">{schedule ? `${schedule.name} (${schedule.type_label})` : 'Belum ada jam kerja'}</Badge>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <TabButton active={tab === 'locations'} onClick={() => setTab('locations')} icon={BuildingIcon} label="Lokasi Kantor" badge={data.locations.length} />
                            <TabButton
                                active={tab === 'office'}
                                onClick={() => setTab('office')}
                                icon={ClockIcon}
                                label="Jadwal Office"
                                badge={schedule?.type === 'office' ? 'Tersedia' : 'Tidak ada'}
                            />
                            <TabButton
                                active={tab === 'shift'}
                                onClick={() => setTab('shift')}
                                icon={RosterIcon}
                                label="Jadwal Shift"
                                badge={schedule?.type === 'shift' ? data.shifts.length : 'Non-Shift'}
                            />
                        </div>

                        {tab === 'locations' &&
                            (data.locations.length === 0 ? (
                                <Empty icon={BuildingIcon} title="Belum Ditempatkan di Kantor" text="Pilih kantor pada data karyawan lewat tombol Ubah." />
                            ) : (
                                <div className="grid gap-3 md:grid-cols-2">
                                    {data.locations.map((location) => (
                                        <LocationCard key={location.id} location={location} />
                                    ))}
                                </div>
                            ))}
                        {tab === 'office' && <OfficeSchedule schedule={schedule} regular={data.regular} />}
                        {tab === 'shift' && <ShiftSchedule schedule={schedule} shifts={data.shifts} />}
                    </div>
                )}

                <DialogFooter>
                    <Button type="button" variant="secondary" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
