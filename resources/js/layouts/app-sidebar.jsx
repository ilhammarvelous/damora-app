import { Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    SidebarRail,
} from '@/components/ui/sidebar';
import { navigation } from '@/config/navigation';
import { BuildingIcon, ChevronDownIcon, CircleIcon } from '@/lib/icons';

// Menu yang bisa dilipat: terbuka otomatis bila salah satu anak sedang aktif
function CollapsibleItem({ item, isActive }) {
    const childActive = item.children.some((child) => isActive(child.href));
    const [open, setOpen] = useState(childActive);

    useEffect(() => {
        if (childActive) setOpen(true);
    }, [childActive]);

    return (
        <Collapsible asChild open={open} onOpenChange={setOpen} className="group/collapsible">
            <SidebarMenuItem>
                <CollapsibleTrigger asChild>
                    <SidebarMenuButton tooltip={item.title} isActive={childActive && !open}>
                        <item.icon />
                        <span>{item.title}</span>
                        <ChevronDownIcon className="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-180" />
                    </SidebarMenuButton>
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <SidebarMenuSub>
                        {item.children.map((child) => (
                            <SidebarMenuSubItem key={child.href}>
                                <SidebarMenuSubButton asChild isActive={isActive(child.href)}>
                                    <Link href={child.href}>
                                        <CircleIcon className="size-3" />
                                        <span>{child.title}</span>
                                    </Link>
                                </SidebarMenuSubButton>
                            </SidebarMenuSubItem>
                        ))}
                    </SidebarMenuSub>
                </CollapsibleContent>
            </SidebarMenuItem>
        </Collapsible>
    );
}

export function AppSidebar(props) {
    const { url, props: pageProps } = usePage();
    const user = pageProps.auth.user;

    // Buang query string (?search=...) agar menu tetap dikenali aktif
    const path = url.split('?')[0];
    const isActive = (href) => (href === '/' ? path === '/' : path === href || path.startsWith(`${href}/`));

    const groups = navigation
        .filter((group) => !group.ownerOnly || user.is_owner)
        .map((group) => ({ ...group, items: group.items.filter((item) => !item.ownerOnly || user.is_owner) }))
        .filter((group) => group.items.length > 0);

    return (
        <Sidebar collapsible="icon" {...props}>
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/">
                                <div className="flex aspect-square size-8 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground">
                                    <BuildingIcon className="size-4" />
                                </div>
                                <div className="grid flex-1 text-left text-sm leading-tight">
                                    <span className="truncate font-semibold">DAMORA HR</span>
                                    <span className="truncate text-xs text-sidebar-foreground/70">{user.company.name}</span>
                                </div>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {groups.map((group) => (
                    <SidebarGroup key={group.label}>
                        <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
                        <SidebarGroupContent>
                            <SidebarMenu>
                                {group.items.map((item) =>
                                    item.children ? (
                                        <CollapsibleItem key={item.title} item={item} isActive={isActive} />
                                    ) : (
                                        <SidebarMenuItem key={item.href}>
                                            <SidebarMenuButton asChild isActive={isActive(item.href)} tooltip={item.title}>
                                                <Link href={item.href}>
                                                    <item.icon />
                                                    <span>{item.title}</span>
                                                </Link>
                                            </SidebarMenuButton>
                                        </SidebarMenuItem>
                                    ),
                                )}
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarFooter>
                <div className="px-2 py-1.5 text-xs group-data-[collapsible=icon]:hidden">
                    <p className="truncate font-medium">{user.email}</p>
                    <p className="text-sidebar-foreground/70">{user.is_owner ? 'Owner' : 'Karyawan'}</p>
                </div>
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}
