import { EmployeePlacementDialog } from '@/components/shared/employee-placement-dialog';
import { workScheduleRoutes } from '@/features/work-schedules/routes';

const routes = {
    members: workScheduleRoutes.employees,
    candidates: workScheduleRoutes.candidates,
    add: workScheduleRoutes.employees,
    remove: workScheduleRoutes.removeEmployee,
};

const texts = {
    placedHeading: 'Memakai jam kerja ini',
    emptyMembers: 'Belum ada karyawan yang memakai jam kerja ini.',
    emptyCandidates: 'Semua karyawan aktif sudah punya jam kerja.',
    candidateHint:
        'Hanya karyawan aktif yang belum punya jam kerja. Untuk memindahkan karyawan, keluarkan dulu dari jam kerja lamanya. Menampilkan maksimal 20 hasil.',
    removeLabel: 'Keluarkan dari jam kerja',
};

export function WorkScheduleEmployeesDialog({ schedule, open, onOpenChange }) {
    if (!schedule) return null;

    return (
        <EmployeePlacementDialog
            open={open}
            onOpenChange={onOpenChange}
            targetId={schedule.id}
            routes={routes}
            texts={texts}
            description={`${schedule.name} (${schedule.type_label}). Satu karyawan memakai satu jam kerja.${
                schedule.type === 'shift' ? ' Jadwal tanggalnya diatur lewat Buat Jadwal Kerja.' : ''
            }`}
        />
    );
}
