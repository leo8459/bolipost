<?php

namespace App\Console\Commands;

use App\Mail\NationalInfographicMail;
use App\Models\AppSetting;
use App\Services\CarteroPendingReport;
use App\Services\NationalReportInfographic;
use App\Services\PendingBitacoraMailService;
use App\Services\ReportMailRecipients;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendNationalPendingReports extends Command
{
    public const SEND_AT = '20:00';

    public const TIMEZONE = 'America/La_Paz';

    protected $signature = 'operations:send-national-pending-reports';

    protected $description = 'Envía los informes nacionales de bitácoras y paquetes pendientes en CARTERO';

    public function __construct(
        private readonly PendingBitacoraMailService $bitacoras,
        private readonly CarteroPendingReport $cartero,
        private readonly ReportMailRecipients $recipients,
        private readonly NationalReportInfographic $infographic,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $now = now(self::TIMEZONE);
        if ($now->format('H:i') < self::SEND_AT) {
            $this->info('Los informes nacionales se envían a partir de las 20:00, hora de Bolivia.');

            return self::SUCCESS;
        }

        $lock = Cache::store('database')->lock('operations:send-national-pending-reports', 3600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        try {
            $date = $now->toDateString();
            $bitacorasSent = $this->sendReport(
                'Bitácoras pendientes',
                PendingBitacoraMailService::RECIPIENTS_SETTING,
                $date,
                fn (array $recipients) => $this->bitacoras->nationalSummary($this->bitacoras->report(), $recipients),
            );
            $carteroSent = $this->sendReport(
                'Pendientes en CARTERO',
                CarteroPendingReport::RECIPIENTS_SETTING,
                $date,
                fn () => $this->cartero->national(),
            );

            return $bitacorasSent && $carteroSent ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function sendReport(string $label, string $setting, string $date, callable $buildReport): bool
    {
        $sent = 0;
        $failed = 0;

        try {
            $recipients = $this->recipients->all($setting);
            $addresses = array_keys($recipients[ReportMailRecipients::NATIONAL] ?? []);
            $sentSetting = $setting.'.automatic_sent';
            $record = json_decode((string) AppSetting::getValue($sentSetting, '{}'), true);
            $successful = ($record['date'] ?? null) === $date ? ($record['recipients'] ?? []) : [];
            $pending = array_diff($addresses, $successful);

            if ($pending === []) {
                $this->info($addresses === [] ? "{$label} sin destinatarios nacionales." : "{$label} ya enviado hoy.");

                return true;
            }

            $report = $buildReport($recipients);
            $image = $this->infographic->render($report);
            foreach ($pending as $email) {
                try {
                    Mail::to($email)->send(new NationalInfographicMail($report, $image));
                } catch (Throwable $exception) {
                    report($exception);
                    $failed++;

                    continue;
                }

                $successful[] = $email;
                AppSetting::setValue($sentSetting, json_encode(['date' => $date, 'recipients' => $successful], JSON_THROW_ON_ERROR));
                $sent++;
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->error("No se pudo completar el envío de {$label}.");

            return false;
        }

        $this->info("{$label}. Enviados {$sent}. Fallidos {$failed}.");

        return $failed === 0;
    }
}
