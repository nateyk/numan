<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramAccount;
use App\Notifications\TelegramBotReply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

class AdminTelegramAlertsController extends Controller
{
    public function challenge(Request $request): RedirectResponse
    {
        $request->session()->forget('admin_telegram_challenge');
        $account = $request->user()->telegramAccount()->firstOrFail();
        abort_unless(filled(config('services.telegram.token')), 503);

        $code = (string) random_int(10000000, 99999999);

        try {
            Notification::route('telegram', $account->chat_id)->notify(
                new TelegramBotReply("Numan Freight admin alert verification code: {$code}\nExpires in 5 minutes. Enter it only in your signed-in admin dashboard.")
            );
        } catch (Throwable) {
            return back()->withErrors(['telegram' => 'Telegram could not deliver the verification code. Check your bot connection.']);
        }

        $request->session()->put('admin_telegram_challenge', [
            'user_id' => $request->user()->id,
            'account_id' => $account->id,
            'chat_id' => $account->chat_id,
            'hash' => Hash::make($code),
            'expires' => now()->addMinutes(5)->timestamp,
        ]);

        return back()->with('success', 'Verification code sent to your private Telegram chat.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'current_password'],
            'mode' => ['required', 'in:urgent,all'],
        ]);

        $challenge = $request->session()->pull('admin_telegram_challenge');
        $code = $request->input('code');

        if (! is_array($challenge) || $challenge['user_id'] !== $request->user()->id
            || $challenge['expires'] < now()->timestamp || ! is_string($code)
            || preg_match('/^[0-9]{8}$/D', $code) !== 1 || ! Hash::check($code, $challenge['hash'])) {
            return back()->withErrors(['telegram' => 'The verification code is invalid or expired. Request a new code.']);
        }

        $updated = TelegramAccount::query()
            ->whereKey($challenge['account_id'])
            ->where('user_id', $request->user()->id)
            ->where('chat_id', $challenge['chat_id'])
            ->update([
                'admin_alerts_mode' => $validated['mode'],
                'admin_alerts_nonce' => Str::random(48),
            ]);

        if ($updated !== 1) {
            return back()->withErrors(['telegram' => 'The Telegram connection changed. Connect and verify again.']);
        }

        return back()->with('success', 'Private Telegram admin alerts enabled.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->session()->forget('admin_telegram_challenge');
        $request->user()->telegramAccount()->update([
            'admin_alerts_mode' => null,
            'admin_alerts_nonce' => null,
        ]);

        return back()->with('success', 'Telegram admin alerts disabled.');
    }

    public function test(Request $request): RedirectResponse
    {
        $account = $request->user()->telegramAccount()->firstOrFail();
        abort_unless(filled(config('services.telegram.token'))
            && $request->user()->notificationChannelEnabled('telegram')
            && in_array($account->admin_alerts_mode, ['urgent', 'all'], true)
            && filled($account->admin_alerts_nonce), 422);

        try {
            Notification::route('telegram', $account->chat_id)->notify(
                new TelegramBotReply('Numan Freight | TEST — Your private admin alert connection is working.')
            );
        } catch (Throwable) {
            return back()->withErrors(['telegram' => 'Telegram did not accept the test message. Check your bot connection.']);
        }

        return back()->with('success', 'Telegram accepted the test message. Check your private chat.');
    }
}
