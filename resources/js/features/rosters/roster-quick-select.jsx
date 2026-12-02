import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SelectIcon } from '@/lib/icons';

export function RosterQuickSelect({ onPick }) {
    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button variant="outline">
                    <SelectIcon />
                    Pilih cepat
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" onCloseAutoFocus={(event) => event.preventDefault()}>
                <DropdownMenuItem onSelect={() => onPick('weekdays')}>Hari kerja (Senin–Jumat)</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => onPick('weekend')}>Akhir pekan (Sabtu–Minggu)</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => onPick('all')}>Semua tanggal</DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => onPick('none')}>Hapus pilihan</DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
