import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { initials } from '@/features/employees/constants';

export function EmployeeAvatar({ employee, className }) {
    return (
        <Avatar className={className}>
            <AvatarImage src={employee.photo_url ?? undefined} alt={`Foto ${employee.full_name}`} className="object-cover" />
            <AvatarFallback>{initials(employee.full_name)}</AvatarFallback>
        </Avatar>
    );
}
