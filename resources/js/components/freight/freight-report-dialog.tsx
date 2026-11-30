import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@inertiajs/react';
import { Flag } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

export default function FreightReportDialog({ ulid }: { ulid: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '', details: '' });

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className="w-full text-muted-foreground"
                onClick={() => setOpen(true)}
            >
                <Flag className="size-4" /> Report listing
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Report listing</DialogTitle>
                        <DialogDescription>
                            Your report is private and will be reviewed by the
                            Numan Freight team.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(`/freight/${ulid}/report`, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    form.reset();
                                    setOpen(false);
                                    toast.success(
                                        'Your report is recorded. Follow up in your support tickets.',
                                    );
                                },
                            });
                        }}
                    >
                        <div className="space-y-2">
                            <Label htmlFor="report-reason">Reason</Label>
                            <select
                                id="report-reason"
                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                                required
                            >
                                <option value="">Select a reason</option>
                                <option value="suspected_fraud">
                                    Suspected fraud
                                </option>
                                <option value="misleading_listing">
                                    Misleading listing
                                </option>
                                <option value="unsafe_cargo">
                                    Unsafe or prohibited cargo
                                </option>
                                <option value="harassment">
                                    Harassment or abuse
                                </option>
                                <option value="other">
                                    Other safety concern
                                </option>
                            </select>
                            {form.errors.reason && (
                                <p className="text-sm text-destructive">
                                    {form.errors.reason}
                                </p>
                            )}
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="report-details">Details</Label>
                            <Textarea
                                id="report-details"
                                value={form.data.details}
                                onChange={(event) =>
                                    form.setData('details', event.target.value)
                                }
                                minLength={10}
                                maxLength={2000}
                                required
                                placeholder="Describe your concern without sharing passwords or financial details."
                            />
                            {form.errors.details && (
                                <p className="text-sm text-destructive">
                                    {form.errors.details}
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    !form.data.reason ||
                                    form.data.details.trim().length < 10
                                }
                            >
                                Submit report
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
