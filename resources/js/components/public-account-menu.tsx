import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInitials } from '@/hooks/use-initials';
import { logout } from '@/routes';
import { dashboard as adminDashboard } from '@/routes/admin';
import { edit } from '@/routes/profile';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    LayoutGrid,
    LogOut,
    Package,
    Settings,
    ShieldAlert,
    UserRound,
} from 'lucide-react';

interface PublicAccountMenuProps {
    onNavigate?: () => void;
    className?: string;
    display?: 'dropdown' | 'inline';
}

/**
 * The signed-in account menu on the public surfaces.
 *
 * The public header used to send signed-in users to the dashboard. That is the
 * wrong destination for an individual, whose dashboard is a one-person
 * workspace they never asked to see, so the menu offers their real destinations
 * and keeps the workspace-shaped ones for people who actually have a team.
 */
export function PublicAccountMenu({
    onNavigate,
    className,
    display = 'dropdown',
}: PublicAccountMenuProps) {
    const {
        props: { auth, is_individual },
        url,
    } = usePage<SharedData>();
    const getInitials = useInitials();
    const user = auth.user;

    if (!user) {
        return null;
    }

    const isSuperadmin = user.is_superadmin === true;
    const showWorkspaceLinks = isSuperadmin || !is_individual;

    // A modal navigation sheet should not open a second floating menu.
    // Render the same account destinations as full-width links on phones.
    if (display === 'inline') {
        const currentPath = url.split('?')[0];
        const itemClassName =
            'flex min-h-11 w-full items-center gap-3 rounded-md px-3 text-left text-sm font-medium text-foreground transition-colors hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';
        const accountLinks = [
            { href: '/my-freight', label: 'My Freight', Icon: Package },
            { href: '/public-profile', label: 'My Profile', Icon: UserRound },
            ...(showWorkspaceLinks
                ? [{ href: '/dashboard', label: 'Dashboard', Icon: LayoutGrid }]
                : []),
            ...(isSuperadmin
                ? [
                      {
                          href: adminDashboard().url,
                          label: 'Admin',
                          Icon: ShieldAlert,
                      },
                  ]
                : []),
        ];

        return (
            <div className="min-w-0">
                <div className="flex min-w-0 items-center gap-3 rounded-lg bg-muted/60 px-3 py-2.5">
                    <Avatar className="size-10 shrink-0 rounded-full">
                        <AvatarImage
                            src={user.avatar_url || user.avatar}
                            alt=""
                        />
                        <AvatarFallback className="rounded-full bg-background text-sm">
                            {getInitials(user.name)}
                        </AvatarFallback>
                    </Avatar>
                    <div className="min-w-0">
                        <p className="text-xs text-muted-foreground">
                            Signed in as
                        </p>
                        <p
                            className="truncate text-sm font-semibold"
                            title={user.name}
                        >
                            {user.name}
                        </p>
                    </div>
                </div>
                <nav aria-label="Account" className="mt-2 grid gap-0.5">
                    {accountLinks.map(({ href, label, Icon }) => {
                        const active = currentPath === href;

                        return (
                            <Link
                                key={href}
                                href={href}
                                className={`${itemClassName}${active ? 'bg-primary/10 font-semibold text-primary' : ''}`}
                                aria-current={active ? 'page' : undefined}
                                onClick={onNavigate}
                            >
                                <Icon
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {label}
                            </Link>
                        );
                    })}
                    <div className="my-1.5 border-t" aria-hidden="true" />
                    <Link
                        href={edit()}
                        className={itemClassName}
                        onClick={onNavigate}
                    >
                        <Settings
                            className="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        Settings
                    </Link>
                    <Link
                        href={logout()}
                        method="post"
                        as="button"
                        className={itemClassName}
                        onClick={onNavigate}
                    >
                        <LogOut
                            className="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        Sign out
                    </Link>
                </nav>
            </div>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className={className}
                    aria-label="Account menu"
                >
                    <Avatar className="size-7 rounded-full">
                        <AvatarImage
                            src={user.avatar_url || user.avatar}
                            alt={user.name}
                        />
                        <AvatarFallback className="rounded-full bg-muted text-xs">
                            {getInitials(user.name)}
                        </AvatarFallback>
                    </Avatar>
                    <span className="hidden max-w-32 truncate sm:inline">
                        {user.name}
                    </span>
                    <ChevronDown className="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuLabel className="truncate">
                    {user.name}
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href="/my-freight" onClick={onNavigate}>
                        <Package className="mr-2" />
                        My Freight
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href="/public-profile" onClick={onNavigate}>
                        <UserRound className="mr-2" />
                        My Profile
                    </Link>
                </DropdownMenuItem>
                {showWorkspaceLinks && (
                    <DropdownMenuItem asChild>
                        <Link href="/dashboard" onClick={onNavigate}>
                            <LayoutGrid className="mr-2" />
                            Dashboard
                        </Link>
                    </DropdownMenuItem>
                )}
                {isSuperadmin && (
                    <DropdownMenuItem asChild>
                        <Link href={adminDashboard()} onClick={onNavigate}>
                            <ShieldAlert className="mr-2" />
                            Admin
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href={edit()} onClick={onNavigate}>
                        <Settings className="mr-2" />
                        Settings
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        href={logout()}
                        method="post"
                        as="button"
                        onClick={onNavigate}
                    >
                        <LogOut className="mr-2" />
                        Sign out
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
