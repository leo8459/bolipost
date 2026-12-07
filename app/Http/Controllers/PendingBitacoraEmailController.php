<?php

namespace App\Http\Controllers;

use App\Mail\NationalInfographicMail;
use App\Services\NationalReportInfographic;
use App\Services\PendingBitacoraMailService;
use App\Services\ReportMailRecipients;
use App\Support\BoliviaDepartments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class PendingBitacoraEmailController extends Controller
{
    public function __construct(
        private readonly PendingBitacoraMailService $service,
        private readonly ReportMailRecipients $recipients,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'department' => ['nullable', 'string', Rule::in([...array_keys(BoliviaDepartments::LABELS), PendingBitacoraMailService::UNASSIGNED])],
        ]);
        $report = $this->service->report();
        $selectedDepartment = $filters['department'] ?? $report['departments']->keys()->first();
        $department = $report['departments']->get($selectedDepartment, [
            'label' => 'Sin departamento identificado',
            'rows' => collect(),
        ]);

        return view('configuracion.pending-bitacora-email', [
            'report' => $report,
            'recipients' => $this->recipients->all(PendingBitacoraMailService::RECIPIENTS_SETTING),
            'selectedDepartment' => $selectedDepartment,
            'department' => $department,
            'canManageRegionalContacts' => $selectedDepartment !== PendingBitacoraMailService::UNASSIGNED,
            'nationalScope' => ReportMailRecipients::NATIONAL,
            'routePrefix' => 'pending-bitacora-email',
        ]);
    }

    public function nationalPreview(NationalReportInfographic $infographic): Response
    {
        $report = $this->service->nationalSummary(
            $this->service->report(),
            $this->recipients->all(PendingBitacoraMailService::RECIPIENTS_SETTING)
        );

        return response($infographic->render($report), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.$report['filename'].'"',
        ]);
    }

    public function storeRecipient(Request $request): RedirectResponse
    {
        [$department, $email, $name] = $this->recipientInput($request, requireName: true);
        $redirect = $this->departmentRedirect($department);
        if (! $this->recipients->add(PendingBitacoraMailService::RECIPIENTS_SETTING, $department, $email, $name)) {
            return $redirect->withErrors(['email' => 'Ese correo ya está guardado en esta lista.'])->withInput();
        }

        $message = $department === ReportMailRecipients::NATIONAL ? 'Destinatario guardado.' : 'Responsable guardado.';

        return $redirect->with('pending_bitacora_status', $message);
    }

    public function destroyRecipient(Request $request): RedirectResponse
    {
        [$department, $email] = $this->recipientInput($request);
        $removed = $this->recipients->remove(PendingBitacoraMailService::RECIPIENTS_SETTING, $department, $email);
        $label = $department === ReportMailRecipients::NATIONAL ? 'Destinatario' : 'Responsable';

        return $this->departmentRedirect($department)->with(
            $removed ? 'pending_bitacora_status' : 'pending_bitacora_warning',
            $removed ? "{$label} eliminado." : 'El correo ya no está en esta lista.'
        );
    }

    public function sendNational(Request $request, NationalReportInfographic $infographic): RedirectResponse
    {
        $data = $request->validate([
            'department' => ['sometimes', 'required', 'string', Rule::in([ReportMailRecipients::NATIONAL])],
            'email' => ['required', 'email:rfc', 'max:254'],
        ], [
            'department.in' => 'El envío de bitácoras está disponible a nivel nacional.',
            'email.required' => 'Seleccione un destinatario del informe nacional.',
            'email.email' => 'Ingrese un correo electrónico válido.',
        ]);
        $email = mb_strtolower(trim($data['email']));
        $redirect = redirect()->route('pending-bitacora-email.index');
        $recipients = $this->recipients->all(PendingBitacoraMailService::RECIPIENTS_SETTING);
        if (! isset($recipients[ReportMailRecipients::NATIONAL][$email])) {
            return $redirect->with('pending_bitacora_warning', 'Seleccione un destinatario guardado en la lista del informe nacional.');
        }

        try {
            $summary = $this->service->nationalSummary($this->service->report(), $recipients);
            Mail::to($email)->send(new NationalInfographicMail($summary, $infographic->render($summary)));
        } catch (Throwable $exception) {
            report($exception);

            return $redirect->with('pending_bitacora_error', 'No se pudo enviar el informe nacional. Intente nuevamente.');
        }

        return $redirect->with('pending_bitacora_status', "Informe nacional enviado a {$email}.");
    }

    private function recipientInput(Request $request, bool $requireName = false): array
    {
        $rules = [
            'department' => ['required', 'string', Rule::in([ReportMailRecipients::NATIONAL, ...array_keys(BoliviaDepartments::LABELS)])],
            'email' => ['required', 'email:rfc', 'max:254'],
        ];
        if ($requireName) {
            $rules['name'] = ['required', 'string', 'max:120'];
        }

        $data = $request->validate($rules, [
            'department.in' => 'Seleccione un departamento válido o el informe nacional.',
            'email.required' => 'Ingrese un correo electrónico.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'name.required' => 'Ingrese el nombre del responsable.',
        ]);

        return [$data['department'], mb_strtolower(trim($data['email'])), $data['name'] ?? null];
    }

    private function departmentRedirect(string $department): RedirectResponse
    {
        $filters = $department === ReportMailRecipients::NATIONAL ? [] : ['department' => $department];

        return redirect()->route('pending-bitacora-email.index', $filters);
    }
}
