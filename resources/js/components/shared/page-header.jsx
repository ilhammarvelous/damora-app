export function PageHeader({ title, description, actions }) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 className="w-fit bg-linear-to-r from-blue-800 via-blue-600 to-sky-400 bg-clip-text pb-1 text-4xl font-semibold tracking-tight text-transparent">
                    {title}
                </h2>
                {description && <p className="text-sm text-muted-foreground">{description}</p>}
            </div>
            {actions && <div className="flex shrink-0 items-center gap-2">{actions}</div>}
        </div>
    );
}
