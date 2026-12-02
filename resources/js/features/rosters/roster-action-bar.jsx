import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { AlertIcon, SaveIcon, SpinnerIcon, UndoIcon } from '@/lib/icons';

export function RosterActionBar({
    selectedCount,
    pendingCount,
    schedules,
    applyMode,
    onApplyModeChange,
    onApply,
    onClearSelection,
    onDiscard,
    onSave,
    processing,
    notice,
    errors,
}) {
    return (
        <div className="sticky bottom-4 z-30 grid gap-3 rounded-lg border bg-background p-3 shadow-lg">
            {(errors.list.length > 0 || errors.general) && (
                <Alert variant="destructive">
                    <AlertIcon />
                    <AlertTitle>Roster belum tersimpan</AlertTitle>
                    <AlertDescription>
                        {errors.general && <p>{errors.general}</p>}
                        {errors.list.slice(0, 5).map((item) => (
                            <p key={item.key}>
                                {item.label}: {item.message}
                            </p>
                        ))}
                        {errors.list.length > 5 && <p>Dan {errors.list.length - 5} sel lainnya (ditandai merah pada kalender).</p>}
                    </AlertDescription>
                </Alert>
            )}

            <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <span className="text-sm tabular-nums" aria-live="polite">
                        {selectedCount} sel dipilih
                    </span>

                    <Select value={applyMode} onValueChange={onApplyModeChange}>
                        <SelectTrigger className="sm:w-64" aria-label="Jenis perubahan">
                            <SelectValue placeholder="Pilih jenis perubahan" />
                        </SelectTrigger>
                        <SelectContent>
                            {schedules.map((schedule) => (
                                <SelectItem key={schedule.id} value={`shift:${schedule.id}`}>
                                    {schedule.name} ({schedule.clock_in_time}–{schedule.clock_out_time})
                                </SelectItem>
                            ))}
                            <SelectItem value="off">Libur</SelectItem>
                            <SelectItem value="clear">Kembalikan ke jadwal otomatis</SelectItem>
                        </SelectContent>
                    </Select>

                    <Button variant="secondary" onClick={onApply} disabled={selectedCount === 0 || applyMode === '' || processing}>
                        Terapkan
                    </Button>
                    <Button variant="ghost" onClick={onClearSelection} disabled={selectedCount === 0 || processing}>
                        Batal pilih
                    </Button>
                </div>

                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {notice || (pendingCount > 0 ? `${pendingCount} perubahan belum disimpan` : 'Tidak ada perubahan')}
                    </span>
                    <Button variant="outline" onClick={onDiscard} disabled={pendingCount === 0 || processing}>
                        <UndoIcon />
                        Batalkan perubahan
                    </Button>
                    <Button onClick={onSave} disabled={pendingCount === 0 || processing}>
                        {processing ? <SpinnerIcon className="animate-spin" /> : <SaveIcon />}
                        Simpan roster
                    </Button>
                </div>
            </div>
        </div>
    );
}
