import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import {
    Check,
    Copy,
    Mail,
    MessageCircle,
    Phone,
    type LucideIcon,
} from 'lucide-react';
import { toast } from 'sonner';

export interface ContactChannelsData {
    phone?: string | null;
    whatsapp?: string | null;
    email?: string | null;
    phone_numbers?: string[];
    whatsapp_numbers?: string[];
}

type ContactEntry = {
    kind: 'phone' | 'whatsapp' | 'email';
    label: string;
    value: string;
    href: string | null;
    action: string;
    Icon: LucideIcon;
};

function uniqueValues(values: Array<string | null | undefined>): string[] {
    return [
        ...new Set(values.map((value) => value?.trim() ?? '').filter(Boolean)),
    ];
}

/**
 * WhatsApp uses an international number without the "+" prefix.
 * Translate common Ethiopian local formats only; never guess other countries.
 */
function whatsappLink(number: string): string | null {
    const digits = number.replace(/\D/g, '');
    let international = digits;

    if (digits.startsWith('00')) {
        international = digits.slice(2);
    } else if (/^0[79]\d{8}$/.test(digits)) {
        international = `251${digits.slice(1)}`;
    } else if (/^[79]\d{8}$/.test(digits)) {
        international = `251${digits}`;
    } else if (!number.trim().startsWith('+') && /^0/.test(digits)) {
        return null;
    }

    return /^\d{10,15}$/.test(international)
        ? `https://wa.me/${international}`
        : null;
}

function contactEntries(contact: ContactChannelsData): ContactEntry[] {
    const phones = uniqueValues([
        contact.phone,
        ...(contact.phone_numbers ?? []),
    ]);
    const whatsapp = uniqueValues([
        contact.whatsapp,
        ...(contact.whatsapp_numbers ?? []),
    ]);
    const email = contact.email?.trim();

    return [
        ...phones.map((value) => ({
            kind: 'phone' as const,
            label: 'Phone',
            value,
            href: `tel:${value.replace(/[^+\d]/g, '')}`,
            action: 'Call',
            Icon: Phone,
        })),
        ...whatsapp.map((value) => ({
            kind: 'whatsapp' as const,
            label: 'WhatsApp',
            value,
            href: whatsappLink(value),
            action: 'Chat',
            Icon: MessageCircle,
        })),
        ...(email
            ? [
                  {
                      kind: 'email' as const,
                      label: 'Email',
                      value: email,
                      href: `mailto:${email}`,
                      action: 'Email',
                      Icon: Mail,
                  },
              ]
            : []),
    ];
}

/**
 * Render only the contact payload released by the reveal endpoint.
 * Use grouped rows where the contact card needs one heading per channel.
 */
export default function ContactChannels({
    contact,
    variant = 'compact',
}: {
    contact: ContactChannelsData;
    variant?: 'compact' | 'full' | 'grouped';
}) {
    const [copiedText, copy] = useClipboard();
    const entries = contactEntries(contact);
    const compact = variant === 'compact';
    const grouped = variant === 'grouped';

    if (entries.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No shared contact details.
            </p>
        );
    }

    const copyValue = async (entry: ContactEntry) => {
        const didCopy = await copy(entry.value);

        if (didCopy) {
            toast.success(`${entry.label} copied`);
        } else {
            toast.error('Unable to copy. Select the contact to copy it.');
        }
    };

    const renderEntry = (entry: ContactEntry) => {
        const Icon = entry.Icon;
        return (
            <div
                role="listitem"
                key={`${entry.kind}-${entry.value}`}
                className={`flex min-w-0 items-center gap-2.5 ${grouped ? 'py-0.5' : compact ? 'py-2' : 'px-3 py-3'}`}
            >
                {!grouped && (
                    <div
                        aria-hidden="true"
                        className={`flex shrink-0 items-center justify-center rounded-md bg-muted/70 ${compact ? 'size-8' : 'size-9'}`}
                    >
                        <Icon
                            className={`size-4 ${entry.kind === 'whatsapp' ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}
                        />
                    </div>
                )}
                <div className="min-w-0 flex-1">
                    {!grouped && (
                        <p className="text-xs text-muted-foreground">
                            {entry.label}
                        </p>
                    )}
                    <p className="text-sm font-medium wrap-anywhere text-foreground tabular-nums">
                        {entry.value}
                    </p>
                </div>
                <div className="flex shrink-0 items-center gap-1">
                    {entry.href && (
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className={
                                grouped
                                    ? 'h-10 px-2.5 shadow-none'
                                    : compact
                                      ? 'h-8 px-2'
                                      : 'h-9 px-3'
                            }
                        >
                            <a
                                href={entry.href}
                                aria-label={`${entry.action} ${entry.value}`}
                                {...(entry.kind === 'whatsapp'
                                    ? {
                                          target: '_blank',
                                          rel: 'noopener noreferrer',
                                      }
                                    : {})}
                            >
                                {entry.action}
                            </a>
                        </Button>
                    )}
                    {!compact && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className={
                                grouped ? 'size-10 shrink-0' : 'size-9 shrink-0'
                            }
                            aria-label={`Copy ${entry.label.toLowerCase()} ${entry.value}`}
                            onClick={() => void copyValue(entry)}
                        >
                            {copiedText === entry.value ? (
                                <Check className="size-4 text-emerald-600" />
                            ) : (
                                <Copy className="size-4" />
                            )}
                        </Button>
                    )}
                </div>
            </div>
        );
    };

    if (grouped) {
        return (
            <div
                role="group"
                aria-label="Shared contact details"
                className="divide-y border-t"
            >
                {Array.from(new Set(entries.map((entry) => entry.kind))).map(
                    (kind) => {
                        const channel = entries.filter(
                            (entry) => entry.kind === kind,
                        );
                        const { Icon, label } = channel[0];

                        return (
                            <div key={kind} className="py-2 last:pb-0">
                                <h3 className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <Icon
                                        aria-hidden="true"
                                        className={
                                            kind === 'whatsapp'
                                                ? 'size-3.5 text-emerald-600 dark:text-emerald-400'
                                                : 'size-3.5'
                                        }
                                    />
                                    {label}
                                </h3>
                                <div role="list" aria-label={label}>
                                    {channel.map(renderEntry)}
                                </div>
                            </div>
                        );
                    },
                )}
            </div>
        );
    }

    return (
        <div
            role="list"
            aria-label="Shared contact details"
            className={
                compact
                    ? 'min-w-0 divide-y divide-border'
                    : 'min-w-0 divide-y divide-border overflow-hidden rounded-lg border bg-card'
            }
        >
            {entries.map(renderEntry)}
        </div>
    );
}
