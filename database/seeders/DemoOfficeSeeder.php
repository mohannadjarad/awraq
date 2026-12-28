<?php

namespace Database\Seeders;

use App\Actions\Activity\LogActivity;
use App\Actions\Requests\CompleteRequest;
use App\Actions\Requests\CreateRequest;
use App\Actions\Requests\SendRequest;
use App\Actions\Templates\DuplicateTemplate;
use App\Enums\ActivityEvent;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\RequestItem;
use App\Models\Template;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Seeds the public demo office "Noor Accounting Office" with a realistic
 * dataset: owner + member accounts, clients, requests in every main state
 * (draft, active with partial progress, overdue active, completed), private
 * demo PDF files, portal links, reminders and activity logs.
 *
 * Demo credentials: owner@awraq.test / password (member@awraq.test / password).
 * All client email addresses use the reserved demo.awraq.test domain, so the
 * demo can never email a real person.
 */
class DemoOfficeSeeder extends Seeder
{
    public const OWNER_EMAIL = 'owner@awraq.test';

    public const OWNER_PASSWORD = 'password';

    public function run(): void
    {
        if (Office::query()->where('slug', 'noor-accounting')->exists()
            || User::query()->where('email', self::OWNER_EMAIL)->exists()) {
            return;
        }

        // The demo drives the real SendRequest / CompleteRequest actions. Swap
        // the mailer for a fake so seeding never queues or sends real email to
        // anyone (all demo clients also use the reserved .test domain).
        Mail::fake();

        $office = Office::factory()->create([
            'name' => 'مكتب النور للمحاسبة',
            'slug' => 'noor-accounting',
            'country' => 'sa',
            'default_locale' => 'ar',
            'timezone' => 'Asia/Riyadh',
            'brand_color' => '#0f766e',
        ]);

        $owner = User::factory()->ownerOf($office)->create([
            'name' => 'أحمد الغامدي',
            'email' => self::OWNER_EMAIL,
            'locale' => 'ar',
        ]);

        User::factory()->memberOf($office)->create([
            'name' => 'سارة القحطاني',
            'email' => 'member@awraq.test',
            'locale' => 'ar',
        ]);

        // One office-owned template (duplicated from the system library) so
        // the library shows both system templates and editable office copies.
        $vatSa = $this->systemTemplate('sa', 'vat');
        app(DuplicateTemplate::class)->handle($vatSa, $office);

        $clients = $this->seedClients($office);

        $requests = app(CreateRequest::class);
        $send = app(SendRequest::class);

        // 1. Active request with partial progress (2 of 5 required items done).
        $vatRequest = $requests->handle($office, $clients['khalid'], [
            'title' => 'مستندات إقرار ضريبة القيمة المضافة — الربع الرابع 2026',
            'message' => 'يرجى تزويدنا بالمستندات التالية لإعداد إقرار ضريبة القيمة المضافة قبل الموعد المحدد. شكراً لتعاونكم.',
            'due_date' => now()->addDays(5)->toDateString(),
            'locale' => 'ar',
        ], $vatSa, $owner);
        $send->handle($vatRequest, $owner);

        $requiredItems = $vatRequest->items()->get()
            ->filter(fn (RequestItem $item) => $item->required && $item->type->isFile())
            ->values();

        $this->attachDemoFile($office, $vatRequest, $requiredItems[0], 'فواتير المبيعات — الربع الرابع.pdf', 'Sales invoices Q4');
        $this->attachDemoFile($office, $vatRequest, $requiredItems[1], 'فواتير المشتريات — الربع الرابع.pdf', 'Purchase invoices Q4');

        // 2. Active request past its due date with no documents uploaded yet.
        $payrollRequest = $requests->handle($office, $clients['noura'], [
            'title' => 'مستندات الرواتب والتأمينات (GOSI) — ديسمبر 2026',
            'message' => 'نحتاج مستندات الرواتب قبل تاريخ الاستحقاق لرفع ملف حماية الأجور في الوقت المحدد.',
            'due_date' => now()->subDays(2)->toDateString(),
            'locale' => 'ar',
        ], $this->systemTemplate('sa', 'payroll'), $owner);
        $send->handle($payrollRequest, $owner);

        // 3. Active request in English for an English-speaking client.
        $auditRequest = $requests->handle($office, $clients['mona'], [
            'title' => 'Annual audit documents — FY 2026',
            'message' => 'Please upload the documents below so we can start preparing the annual financial statements.',
            'due_date' => now()->addDays(10)->toDateString(),
            'locale' => 'en',
        ], $this->systemTemplate('sa', 'audit'), $owner);
        $send->handle($auditRequest, $owner);

        // 4. Completed request: every required item is answered with a file.
        $zakatRequest = $requests->handle($office, $clients['faisal'], [
            'title' => 'مستندات إقرار الزكاة وضريبة الدخل — 2026',
            'message' => 'يرجى تزويدنا بمستندات إقرار الزكاة وضريبة الدخل السنوي.',
            'due_date' => now()->subDays(10)->toDateString(),
            'locale' => 'ar',
        ], $this->systemTemplate('sa', 'zakat'), $owner);
        $send->handle($zakatRequest, $owner);

        $completedItems = $zakatRequest->items()->get()
            ->filter(fn (RequestItem $item) => $item->required)
            ->values();

        foreach ($completedItems as $index => $item) {
            if ($item->type->isFile()) {
                $this->attachDemoFile(
                    $office,
                    $zakatRequest,
                    $item,
                    $item->title.'.pdf',
                    'Zakat return document '.($index + 1),
                );
            } else {
                $item->forceFill([
                    'response_value' => '1',
                    'answered_at' => now()->subDays(4),
                ])->save();
            }
        }

        app(CompleteRequest::class)->handle($zakatRequest, 'client');
        $zakatRequest->forceFill(['completed_at' => now()->subDays(3)])->save();

        // 5. Draft request prepared for an Egyptian client (not sent yet).
        $requests->handle($office, $clients['omar'], [
            'title' => 'مستندات إقرار ضريبة القيمة المضافة — ديسمبر 2026',
            'message' => 'قائمة المستندات المطلوبة لإعداد إقرار ضريبة القيمة المضافة.',
            'due_date' => now()->addDays(7)->toDateString(),
            'locale' => 'ar',
        ], $this->systemTemplate('eg', 'vat'), $owner);
    }

    /**
     * @return array<string, Client>
     */
    private function seedClients(Office $office): array
    {
        $clients = [
            'khalid' => [
                'name' => 'خالد العتيبي',
                'company' => 'شركة الأفق للتجارة',
                'email' => 'khaled@demo.awraq.test',
                'phone' => '+966500000101',
                'locale' => 'ar',
                'notes' => 'عميل رئيسي — إقرارات شهرية.',
            ],
            'noura' => [
                'name' => 'نورة الحربي',
                'company' => 'مؤسسة نورة للحلول التقنية',
                'email' => 'noura@demo.awraq.test',
                'phone' => '+966500000102',
                'locale' => 'ar',
                'notes' => null,
            ],
            'faisal' => [
                'name' => 'فيصل الدوسري',
                'company' => 'شركة مدار للاستثمار',
                'email' => 'faisal@demo.awraq.test',
                'phone' => '+966500000103',
                'locale' => 'ar',
                'notes' => 'إقرار الزكاة السنوي.',
            ],
            'mona' => [
                'name' => 'Mona Al-Shehri',
                'company' => 'Mona Dental Clinic',
                'email' => 'mona@demo.awraq.test',
                'phone' => '+966500000104',
                'locale' => 'en',
                'notes' => 'Prefers English communication.',
            ],
            'omar' => [
                'name' => 'عمر حسن',
                'company' => 'شركة النيل للتجارة',
                'email' => 'omar@demo.awraq.test',
                'phone' => '+201000000105',
                'locale' => 'ar',
                'notes' => 'عميل في مصر — إقرار القيمة المضافة.',
            ],
            'layla' => [
                'name' => 'ليلى عبدالله',
                'company' => 'مؤسسة بداية',
                'email' => 'layla@demo.awraq.test',
                'phone' => '+966500000106',
                'locale' => 'ar',
                'notes' => 'عميل جديد — لم تُنشأ له طلبات بعد.',
            ],
        ];

        $models = [];

        foreach ($clients as $key => $data) {
            $models[$key] = Client::create([
                'office_id' => $office->id,
                ...$data,
            ]);
        }

        return $models;
    }

    private function systemTemplate(string $market, string $category): Template
    {
        return Template::query()
            ->where('is_system', true)
            ->whereNull('office_id')
            ->where('market', $market)
            ->where('category', $category)
            ->firstOrFail();
    }

    private function attachDemoFile(Office $office, DocumentRequest $request, RequestItem $item, string $originalName, string $label): void
    {
        $diskName = (string) config('portal.disk', 'local');
        $path = 'offices/'.$office->id
            .'/requests/'.$request->id
            .'/items/'.$item->id
            .'/'.Str::uuid().'.pdf';

        $pdf = $this->makePdf($label);
        Storage::disk($diskName)->put($path, $pdf);

        $file = DocumentFile::withoutGlobalScope('office')->create([
            'office_id' => $office->id,
            'request_id' => $request->id,
            'request_item_id' => $item->id,
            'original_name' => $originalName,
            'path' => $path,
            'disk' => $diskName,
            'mime' => 'application/pdf',
            'size' => strlen($pdf),
            'checksum' => hash('sha256', $pdf),
            'scan_status' => 'clean',
            'uploaded_at' => now()->subHours(6),
        ]);

        if ($item->answered_at === null) {
            $item->forceFill(['answered_at' => now()->subHours(6)])->save();
        }

        app(LogActivity::class)->handle(
            $office->id,
            $request,
            'client',
            null,
            ActivityEvent::ItemFileUploaded,
            [
                'file_id' => $file->id,
                'item_id' => $item->id,
                'name' => $originalName,
                'size' => $file->size,
            ],
        );
    }

    /**
     * Build a small, valid single-page PDF (ASCII text only) for demo downloads.
     */
    private function makePdf(string $label): string
    {
        $text = trim((string) preg_replace('/[^\x20-\x7E]/', '', $label)) ?: 'Awraq demo document';
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);

        $stream = "BT\n/F1 18 Tf\n72 760 Td\n(Awraq - demo document) Tj\n0 -28 Td\n/F1 12 Tf\n({$text}) Tj\nET";

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            5 => '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= 'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
