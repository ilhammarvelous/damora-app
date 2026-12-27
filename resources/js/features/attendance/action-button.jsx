import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export function ActionButton({ label, icon: Icon, onClick, className }) {
    return (
        <Button type="button" variant="outline" size="icon" className={cn('size-7', className)} onClick={onClick} aria-label={label} title={label}>
            <Icon className="size-3.5" />
        </Button>
    );
}

export const ACTION_TONES = {
    card: 'border-teal-600 bg-teal-600 text-white hover:bg-teal-700 hover:text-white',
    add: 'border-blue-600 text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-950',
    edit: 'border-sky-600 bg-sky-600 text-white hover:bg-sky-700 hover:text-white',
    delete: 'border-red-600 bg-red-600 text-white hover:bg-red-700 hover:text-white',
};
