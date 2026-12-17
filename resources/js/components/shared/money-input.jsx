import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

const group = (digits) => digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

export function MoneyInput({ id, value, onChange, maxDigits = 10, disabled = false, placeholder = '0', className }) {
    const display = value === '' || value === null || value === undefined ? '' : group(String(value));

    const handleChange = (event) => {
        const digits = event.target.value
            .replace(/\D/g, '')
            .slice(0, maxDigits)
            .replace(/^0+(?=\d)/, '');

        onChange(digits);
    };

    return (
        <div className="relative">
            <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">Rp</span>
            <Input
                id={id}
                inputMode="numeric"
                autoComplete="off"
                value={display}
                onChange={handleChange}
                disabled={disabled}
                placeholder={placeholder}
                className={cn('pl-9 tabular-nums', className)}
            />
        </div>
    );
}
