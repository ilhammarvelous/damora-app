import { GlobeIcon, SmartphoneIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

export function PlatformTag({ log }) {
    if (!log?.platform) return null;

    const mobile = log.platform === 'mobile';
    const Icon = mobile ? SmartphoneIcon : GlobeIcon;

    return (
        <span className={cn('inline-flex items-center gap-1 text-[11px]', mobile ? 'text-teal-600 dark:text-teal-400' : 'text-sky-600 dark:text-sky-400')} title={log.device ?? undefined}>
            <Icon className="size-3" />
            {log.platform_label}
        </span>
    );
}
