import BrandLockup from '@/components/brand-lockup';
import { PostFreightButton } from '@/components/profile/post-freight-button';
import { ProfileSetupDialog } from '@/components/profile/profile-setup-dialog';
import { PublicAccountMenu } from '@/components/public-account-menu';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { login, register } from '@/routes';
import { discovery, myInterests } from '@/routes/freight';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bookmark, Compass, Menu, Plus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

/**
 * The freight-scoped chrome for the public browse pages.
 *
 * This used to be the landing template's header: a "Laravel SAAS Starter"
 * wordmark over four anchor links (#features, #pricing, #testimonials, #faq)
 * that did nothing on /freight, closing with the starter kit's own footer
 * pitch. On a public trust surface the chrome is the credibility, so the
 * browse pages carry the product's own mark and real destinations now.
 */

const navLinks = [
    { href: discovery(), label: 'Browse', Icon: Compass },
    { href: myInterests(), label: 'My Interests', Icon: Bookmark },
];

const postLinkClass =
    'h-auto bg-transparent p-0 text-sm font-medium text-muted-foreground shadow-none hover:bg-transparent hover:text-foreground';

function AccountLinks({
    canRegister = true,
    onNavigate,
    inline = false,
}: {
    canRegister?: boolean;
    onNavigate?: () => void;
    inline?: boolean;
}) {
    const { auth } = usePage<SharedData>().props;

    if (auth.user) {
        return (
            <PublicAccountMenu
                onNavigate={onNavigate}
                display={inline ? 'inline' : 'dropdown'}
            />
        );
    }

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className={inline ? 'min-h-11 w-full justify-start' : undefined}
                asChild
            >
                <Link href={login()} onClick={onNavigate}>
                    Sign in
                </Link>
            </Button>
            {canRegister && (
                <Button
                    size="sm"
                    className={inline ? 'min-h-11 w-full' : undefined}
                    asChild
                >
                    <Link href={register()} onClick={onNavigate}>
                        Register
                    </Link>
                </Button>
            )}
        </>
    );
}

export function DiscoveryHeader({
    canRegister = true,
}: {
    canRegister?: boolean;
}) {
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [profileSetupOpen, setProfileSetupOpen] = useState(false);
    const resumePosting = useRef<(() => void) | null>(null);
    const page = usePage<SharedData>();
    const currentUrl = page.url.split('?')[0];
    const interestsEnabled = page.props.marketplace?.interests_enabled ?? false;
    const links = interestsEnabled
        ? navLinks
        : navLinks.filter((link) => link.label !== 'My Interests');
    const closeMobileMenu = () => setMobileMenuOpen(false);

    useEffect(() => {
        const desktop = window.matchMedia('(min-width: 48rem)');
        const closeOnDesktop = (event: MediaQueryListEvent) => {
            if (event.matches) setMobileMenuOpen(false);
        };

        desktop.addEventListener('change', closeOnDesktop);
        return () => desktop.removeEventListener('change', closeOnDesktop);
    }, []);

    return (
        <header className="sticky top-0 z-50 w-full border-b bg-background/95 backdrop-blur-sm">
            <div className="mx-auto flex h-14 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <Link
                    href={discovery()}
                    aria-label="Numan Freight — browse freight"
                    className="flex shrink-0 items-center"
                >
                    <BrandLockup />
                </Link>

                <nav
                    aria-label="Freight"
                    className="hidden items-center gap-1 md:flex"
                >
                    {links.map((link) => (
                        <Link
                            key={link.href.url}
                            href={link.href}
                            aria-current={
                                currentUrl === link.href.url
                                    ? 'page'
                                    : undefined
                            }
                            className={`rounded-md px-3 py-2 text-sm font-medium transition-colors ${
                                currentUrl === link.href.url
                                    ? 'text-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {link.label}
                        </Link>
                    ))}
                    <PostFreightButton
                        label="Post a Load"
                        className={postLinkClass}
                    />
                    <span className="ml-2 flex items-center gap-2">
                        <AccountLinks canRegister={canRegister} />
                    </span>
                </nav>

                <Sheet open={mobileMenuOpen} onOpenChange={setMobileMenuOpen}>
                    <SheetTrigger asChild>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-11 md:hidden"
                            aria-label="Open navigation menu"
                        >
                            <Menu className="size-5" aria-hidden="true" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent
                        side="right"
                        showCloseButton={false}
                        onCloseAutoFocus={() => {
                            if (resumePosting.current)
                                setProfileSetupOpen(true);
                        }}
                        overlayClassName="bg-brand-navy/40 backdrop-blur-[3px] motion-reduce:animate-none dark:bg-black/65"
                        className="h-dvh w-[min(86vw,22rem)] max-w-none gap-0 overflow-hidden bg-card shadow-xl data-[state=closed]:duration-200 data-[state=open]:duration-300 motion-reduce:animate-none sm:max-w-none"
                    >
                        <SheetHeader className="flex-row items-center justify-between gap-2 border-b py-2 pt-[max(0.5rem,env(safe-area-inset-top))] pr-[max(0.75rem,env(safe-area-inset-right))] pl-4">
                            <SheetTitle className="sr-only">
                                Freight navigation
                            </SheetTitle>
                            <SheetDescription className="sr-only">
                                Browse freight pages and manage your account.
                            </SheetDescription>
                            <Link
                                href={discovery()}
                                onClick={closeMobileMenu}
                                aria-label="Numan Freight — browse freight"
                                className="min-w-0 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <BrandLockup wordmarkClassName="w-[112px]" />
                            </Link>
                            <SheetClose asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-11 shrink-0 rounded-full bg-muted"
                                    aria-label="Close navigation menu"
                                >
                                    <X className="size-5" aria-hidden="true" />
                                </Button>
                            </SheetClose>
                        </SheetHeader>

                        <div
                            data-test="freight-navigation-scroll"
                            className="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain px-4 py-4 pr-[max(1rem,env(safe-area-inset-right))] pb-[max(1rem,env(safe-area-inset-bottom))]"
                        >
                            <nav
                                aria-label="Freight pages"
                                className="grid gap-1"
                            >
                                {links.map(({ href, label, Icon }) => {
                                    const active = currentUrl === href.url;

                                    return (
                                        <Link
                                            key={href.url}
                                            href={href}
                                            aria-current={
                                                active ? 'page' : undefined
                                            }
                                            onClick={closeMobileMenu}
                                            className={`flex min-h-11 items-center gap-3 rounded-md px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${active ? 'bg-primary/10 font-semibold text-primary' : 'text-foreground hover:bg-muted'}`}
                                        >
                                            <Icon
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            {label === 'Browse'
                                                ? 'Browse freight'
                                                : label}
                                        </Link>
                                    );
                                })}
                                <PostFreightButton
                                    label="Post a Load"
                                    className="mt-2 min-h-11 w-full gap-2"
                                    onBeforePost={() => {
                                        closeMobileMenu();
                                        return true;
                                    }}
                                    onProfileSetup={(resume) => {
                                        resumePosting.current = resume;
                                        closeMobileMenu();
                                    }}
                                >
                                    <Plus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Post a Load
                                </PostFreightButton>
                            </nav>

                            <div className="grid gap-1 border-t pt-4">
                                <AccountLinks
                                    canRegister={canRegister}
                                    onNavigate={closeMobileMenu}
                                    inline
                                />
                            </div>
                        </div>
                    </SheetContent>
                </Sheet>
                <ProfileSetupDialog
                    open={profileSetupOpen}
                    onOpenChange={(open) => {
                        setProfileSetupOpen(open);
                        if (!open) resumePosting.current = null;
                    }}
                    onComplete={() => {
                        setProfileSetupOpen(false);
                        resumePosting.current?.();
                        resumePosting.current = null;
                    }}
                />
            </div>
        </header>
    );
}

export function DiscoveryFooter() {
    const { marketplace } = usePage<SharedData>().props;
    const interestsEnabled = marketplace?.interests_enabled ?? false;

    return (
        <footer className="border-t">
            <div className="mx-auto flex w-full max-w-7xl flex-col items-center justify-between gap-2 px-4 py-6 text-xs text-muted-foreground sm:flex-row sm:px-6 lg:px-8">
                <p>© {new Date().getFullYear()} Numan Freight</p>
                <nav
                    aria-label="Footer"
                    className="flex flex-wrap items-center justify-center gap-4"
                >
                    <Link
                        href={discovery()}
                        className="transition-colors hover:text-foreground"
                    >
                        Browse freight
                    </Link>
                    <PostFreightButton
                        label="Post a load"
                        className={`${postLinkClass} text-xs`}
                    />
                    {interestsEnabled && (
                        <Link
                            href={myInterests()}
                            className="transition-colors hover:text-foreground"
                        >
                            My interests
                        </Link>
                    )}
                </nav>
            </div>
        </footer>
    );
}
