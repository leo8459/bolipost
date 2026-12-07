<?php

namespace App\Http\Controllers;

use App\Mail\NationalInfographicMail;
use App\Services\CarteroPendingReport;
use App\Services\NationalReportInfographic;
use App\Services\ReportMailRecipients;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

class CarteroPendingEmailController extends Controller
{
    public function __construct(
        private readonly CarteroPendingReport $reports,
        private readonly ReportMailRecipients $recipients,
        private readonly NationalReportInfographic $infographic,
    ) {}

    public function index(): View
    {
        return view('configuracion.pending-cartero-email', [
            'report' => $this->reports->national(),
            'recipients' => $this->recipients->all(CarteroPendingReport::RECIPIENTS_SETTING),
            'nationalScope' => ReportMailRecipients::NATIONAL,
            'routePrefix' => 'pending-cartero-email',
        ]);
    }

    public function preview(): Response
    {
        $report = $this->reports->national();

        return response($this->infographic->render($report), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.$report['filename'].'"',
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        [$email] = $this->recipientInput($request);
        $redirect = redirect()->route('pending-cartero-email.index');
        $recipients = $this->recipients->all(CarteroPendingReport::RECIPIENTS_SETTING);
        if (! isset($recipients[ReportMailRecipients::NATIONAL][$email])) {
            return $redirect->with('pending_cartero_warning', 'Seleccione un destinatario guardado en la lista del informe nacional.');
        }

        try {
            $report = $this->reports->national();
            Mail::to($email)->send(new NationalInfographicMail($report, $this->infographic->render($report)));
        } catch (Throwable $exception) {
            report($exception);

            return $redirect->with('pending_cartero_error', 'No se pudo enviar el informe nacional. Intente nuevamente.');
        }

        return $redirect->with('pending_cartero_status', "Informe nacional enviado a {$email}.");
    }

    public function storeRecipient(Request $request): RedirectResponse
    {
        [$email, $name] = $this->recipientInput($request, requireName: true);
        $redirect = redirect()->route('pending-cartero-email.index');
        if (! $this->recipients->add(CarteroPendingReport::RECIPIENTS_SETTING, ReportMailRecipients::NATIONAL, $email, $name)) {
            return $redirect->withErrors(['email' => 'Ese correo ya está guardado en esta lista.'])->withInput();
        }

        return $redirect->with('pending_cartero_status', 'Destinatario guardado.');
    }

    public function destroyRecipient(Request $request): RedirectResponse
    {
        [$email] = $this->recipientInput($request);
        $removed = $this->recipients->remove(CarteroPendingReport::RECIPIENTS_SETTING, ReportMailRecipients::NATIONAL, $email);

        return redirect()->route('pending-cartero-email.index')->with(
            $removed ? 'pending_cartero_status' : 'pending_cartero_warning',
            $removed ? 'Destinatario eliminado.' : 'El correo ya no está en esta lista.'
        );
    }

    private function recipientInput(Request $request, bool $requireName = false): array
    {
        $rules = ['email' => ['required', 'email:rfc', 'max:254']];
        if ($requireName) {
            $rules['name'] = ['required', 'string', 'max:120'];
        }
        $data = $request->validate($rules, [
            'email.required' => 'Ingrese un correo electrónico.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'name.required' => 'Ingrese el nombre del destinatario.',
        ]);

        return [mb_strtolower(trim($data['email'])), $data['name'] ?? null];
    }
}
