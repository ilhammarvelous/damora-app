import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cellView, formatWeekday, TONES } from '@/features/schedule-board/constants';
import { TYPE_BADGE } from '@/features/work-schedules/constants';
import { AlertIcon, CalendarIcon, ClockIcon, CoffeeIcon, MoonIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

function Line({ icon: Icon, label, children }) {
    return (
        <div className="flex items-center justify-between gap-3 border-b px-4 py-2.5 text-sm last:border-b-0">
            <span className="flex items-center gap-2 text-muted-foreground">
                <Icon className="size-4" />
                {label}
            </span>
            <span className="text-right font-semibold tabular-nums">{children}</span>
        </div>
    );
}

export function ScheduleCellDialog({ target, open, onOpenChange }) {
    if (!target) return null;

    const { row, cell } = target;
    const view = cellView(cell);
    const detail = cell.detail;

    const note =
        cell.status === 'shift'
            ? cell.source === 'office'
                ? 'Jadwal kerja Office tetap dan berlaku berulang setiap minggu.'
                : 'Jadwal shift ditetapkan per tanggal lewat pengajuan yang sudah disetujui.'
            : cell.status === 'day_off'
              ? `${cell.holiday ? `Hari libur: ${cell.holiday}. ` : ''}${cell.reason_label ?? 'Libur'}.`
              : 'Karyawan belum punya jadwal pada tanggal ini. Untuk karyawan Shift, buat lewat Buat Jadwal Kerja.';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <CalendarIcon className="size-5 text-primary" />
                        Rincian Jadwal Kerja
                    </DialogTitle>
                </DialogHeader>

                <div className="grid grid-cols-2 gap-x-4 gap-y-3 rounded-lg border bg-muted/30 p-4 text-sm">
                    <div>
                        <p className="text-muted-foreground">Nama Karyawan</p>
                        <p className="font-bold">{row.full_name}</p>
                    </div>
                    <div className="text-right">
                        <p className="text-muted-foreground">No. Karyawan</p>
                        <p className="font-bold">{row.employee_code}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground">Jabatan</p>
                        <p>{row.position_name ?? '-'}</p>
                    </div>
                    <div className="text-right">
                        <p className="text-muted-foreground">Tanggal & Hari</p>
                        <p className="font-bold text-primary">
                            {formatWeekday(cell.date)}, {cell.date}
                        </p>
                    </div>
                </div>

                <div className="overflow-hidden rounded-lg border">
                    <div className="flex items-center justify-between gap-2 border-b bg-muted/30 px-4 py-3">
                        <span className="font-bold uppercase">{cell.schedule_name ?? row.schedule_name ?? view.title}</span>
                        {(cell.source ?? row.schedule_type) && (
                            <Badge className={cn(TYPE_BADGE[cell.source ?? row.schedule_type])}>
                                {(cell.source ?? row.schedule_type) === 'shift' ? 'Shift' : 'Office'}
                            </Badge>
                        )}
                    </div>

                    {detail ? (
                        <>
                            <Line icon={ClockIcon} label="Jam Kerja (Masuk - Pulang)">
                                {detail.start_time} - {detail.end_time}
                                {detail.crosses_midnight && <MoonIcon className="ml-1.5 inline size-3.5" aria-label="Melewati tengah malam" />}
                            </Line>
                            <Line icon={CoffeeIcon} label="Jam Istirahat">
                                {detail.break_start_time ? `${detail.break_start_time} - ${detail.break_end_time}` : '-'}
                            </Line>
                            <Line icon={ClockIcon} label="Batas Awal Presensi">
                                {detail.check_in_open_minutes} menit sebelum jam masuk
                            </Line>
                            <Line icon={ClockIcon} label="Batas Akhir Presensi">
                                {detail.late_tolerance_minutes === 0 ? 'Tepat waktu' : `${detail.late_tolerance_minutes} menit setelah jam masuk`}
                            </Line>
                            <Line icon={ClockIcon} label="Total Jam Kerja">
                                {detail.work_label}
                            </Line>
                        </>
                    ) : (
                        <div className={cn('m-4 rounded-md border px-4 py-5 text-center text-sm font-semibold', TONES[view.tone])}>
                            {view.title}
                            {view.subtitle !== '-' && <div className="mt-0.5 font-normal">{view.subtitle}</div>}
                        </div>
                    )}
                </div>

                <Alert>
                    <AlertIcon />
                    <AlertDescription>{note}</AlertDescription>
                </Alert>

                <DialogFooter>
                    <Button type="button" variant="secondary" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
