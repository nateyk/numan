import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm, usePage } from '@inertiajs/react';
import { Send } from 'lucide-react';

export interface AdminTelegramSettings {
    available: boolean;
    queue_configured: boolean;
    connected: boolean;
    username: string | null;
    mode: 'urgent' | 'all' | null;
    channel_enabled: boolean;
    challenge_pending: boolean;
}

const endpoint = '/admin/system-notifications/telegram';

export default function AdminTelegramAlertSettings({
    telegram,
}: {
    telegram: AdminTelegramSettings;
}) {
    const { errors } = usePage().props;
    const form = useForm({
        code: '',
        password: '',
        mode: telegram.mode ?? 'urgent',
    });
    const enabled = telegram.mode !== null && telegram.channel_enabled;

    return (
        <section className="space-y-4 rounded-md border bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h3 className="flex items-center gap-2 text-sm font-semibold">
                        <Send className="size-4" />
                        Telegram admin alerts
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        Receive private operational alerts from the Numan
                        Freight bot.
                    </p>
                </div>
                <Badge variant="outline">
                    {enabled && telegram.available && telegram.queue_configured
                        ? 'Enabled'
                        : telegram.connected
                          ? 'Connected'
                          : 'Not connected'}
                </Badge>
            </div>
            {!telegram.available && (
                <p className="text-sm text-muted-foreground">
                    Telegram is not configured on the server.
                </p>
            )}
            {!telegram.queue_configured && (
                <p className="text-sm text-muted-foreground">
                    An asynchronous queue worker is required for automatic
                    delivery.
                </p>
            )}
            {telegram.available && !telegram.connected && (
                <div className="flex flex-wrap items-center gap-3">
                    <Button asChild size="sm">
                        <a href="/settings/telegram/connect">
                            Connect Telegram
                        </a>
                    </Button>
                    <span className="text-xs text-muted-foreground">
                        Open the bot, press Start, then return and refresh this
                        page.
                    </span>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => router.reload()}
                    >
                        Refresh status
                    </Button>
                </div>
            )}
            {telegram.connected && (
                <div className="space-y-3">
                    <p className="text-sm text-muted-foreground">
                        Linked account:{' '}
                        {telegram.username
                            ? '@' + telegram.username
                            : 'Verified private chat'}
                    </p>
                    {!telegram.channel_enabled && (
                        <p className="text-sm text-muted-foreground">
                            Telegram delivery is paused in your{' '}
                            <a
                                href="/settings/notifications"
                                className="underline"
                            >
                                notification preferences
                            </a>
                            .
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {telegram.available && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        endpoint + '/challenge',
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {telegram.mode
                                    ? 'Change alert preferences'
                                    : 'Send verification code'}
                            </Button>
                        )}
                        {enabled && telegram.available && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        endpoint + '/test',
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Send test
                            </Button>
                        )}
                        {telegram.mode && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.delete(endpoint, {
                                        preserveScroll: true,
                                    })
                                }
                            >
                                Disable alerts
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                router.delete('/settings/telegram', {
                                    preserveScroll: true,
                                })
                            }
                        >
                            Disconnect
                        </Button>
                    </div>
                    {telegram.challenge_pending && telegram.available && (
                        <form
                            className="grid max-w-md gap-3 border-t pt-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.post(endpoint + '/confirm', {
                                    preserveScroll: true,
                                    onFinish: () =>
                                        form.reset('code', 'password'),
                                });
                            }}
                        >
                            <label className="grid gap-1 text-sm font-medium">
                                Verification code
                                <Input
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={8}
                                    value={form.data.code}
                                    onChange={(event) =>
                                        form.setData('code', event.target.value)
                                    }
                                    required
                                />
                            </label>
                            <label className="grid gap-1 text-sm font-medium">
                                Current password
                                <Input
                                    type="password"
                                    autoComplete="current-password"
                                    value={form.data.password}
                                    onChange={(event) =>
                                        form.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </label>
                            {form.errors.password && (
                                <p className="text-sm text-destructive">
                                    {form.errors.password}
                                </p>
                            )}
                            <label className="grid gap-1 text-sm font-medium">
                                Alert preference
                                <select
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                    value={form.data.mode}
                                    onChange={(event) =>
                                        form.setData(
                                            'mode',
                                            event.target.value === 'all'
                                                ? 'all'
                                                : 'urgent',
                                        )
                                    }
                                >
                                    <option value="urgent">
                                        Action required and critical alerts
                                    </option>
                                    <option value="all">
                                        All admin system alerts
                                    </option>
                                </select>
                            </label>
                            <Button
                                className="w-fit"
                                size="sm"
                                disabled={
                                    form.processing ||
                                    form.data.code.length !== 8
                                }
                            >
                                Verify and enable
                            </Button>
                        </form>
                    )}
                </div>
            )}
            {errors.telegram && (
                <p role="alert" className="text-sm text-destructive">
                    {errors.telegram}
                </p>
            )}
        </section>
    );
}
