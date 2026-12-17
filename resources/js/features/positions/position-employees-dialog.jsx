import { EmployeePlacementDialog } from '@/components/shared/employee-placement-dialog';
import { positionRoutes } from '@/features/positions/routes';

const routes = {
    members: positionRoutes.employees,
    candidates: positionRoutes.candidates,
    add: positionRoutes.employees,
    remove: positionRoutes.removeEmployee,
};

const texts = {
    placedHeading: 'Memegang jabatan ini',
    emptyMembers: 'Belum ada karyawan yang memegang jabatan ini.',
    emptyCandidates: 'Semua karyawan aktif sudah memiliki jabatan.',
    candidateHint:
        'Hanya karyawan aktif yang belum punya jabatan. Untuk memindahkan karyawan, keluarkan dulu dari jabatan lamanya. Menampilkan maksimal 20 hasil.',
    removeLabel: 'Keluarkan dari jabatan',
};

export function PositionEmployeesDialog({ position, open, onOpenChange }) {
    if (!position) return null;

    return (
        <EmployeePlacementDialog
            open={open}
            onOpenChange={onOpenChange}
            targetId={position.id}
            routes={routes}
            texts={texts}
            description={`${position.name}. Satu karyawan memegang satu jabatan.`}
        />
    );
}
