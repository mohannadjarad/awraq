<?php

namespace Database\Seeders;

use App\Enums\ItemType;
use App\Enums\Market;
use App\Models\Template;
use Illuminate\Database\Seeder;

class TemplatePackSeeder extends Seeder
{
    /**
     * Seed the system template library: Saudi (5), Egypt (5) and General (2).
     *
     * Templates are global (office_id = null, is_system = true) and bilingual.
     * The seeder is idempotent: a pack template is only created when no system
     * template with the same Arabic name exists yet.
     */
    public function run(): void
    {
        foreach ($this->templates() as $pack) {
            $exists = Template::query()
                ->where('is_system', true)
                ->whereNull('office_id')
                ->where('name_ar', $pack['name_ar'])
                ->exists();

            if ($exists) {
                continue;
            }

            $template = Template::create([
                'office_id' => null,
                'market' => $pack['market']->value,
                'category' => $pack['category'],
                'is_system' => true,
                'name_ar' => $pack['name_ar'],
                'name_en' => $pack['name_en'],
                'description_ar' => $pack['description_ar'],
                'description_en' => $pack['description_en'],
            ]);

            foreach ($pack['items'] as $index => $item) {
                $type = $item['type'] ?? ItemType::File;

                $template->items()->create([
                    'title_ar' => $item['title_ar'],
                    'title_en' => $item['title_en'],
                    'description_ar' => $item['description_ar'] ?? null,
                    'description_en' => $item['description_en'] ?? null,
                    'type' => $type,
                    'required' => $item['required'] ?? true,
                    'options' => $item['options'] ?? null,
                    'accepted_types' => $item['accepted_types'] ?? null,
                    'max_files' => $item['max_files'] ?? ($type === ItemType::File ? (int) config('portal.max_files_per_item', 10) : 1),
                    'sort_order' => $index,
                ]);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function pack(Market $market, string $category, string $nameAr, string $nameEn, string $descriptionAr, string $descriptionEn, array $items): array
    {
        return [
            'market' => $market,
            'category' => $category,
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'description_ar' => $descriptionAr,
            'description_en' => $descriptionEn,
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function file(string $titleAr, string $titleEn, bool $required = true, ?int $maxFiles = null, ?array $acceptedTypes = null): array
    {
        return [
            'title_ar' => $titleAr,
            'title_en' => $titleEn,
            'type' => ItemType::File,
            'required' => $required,
            'max_files' => $maxFiles ?? (int) config('portal.max_files_per_item', 10),
            'accepted_types' => $acceptedTypes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function textarea(string $titleAr, string $titleEn, bool $required = true): array
    {
        return [
            'title_ar' => $titleAr,
            'title_en' => $titleEn,
            'type' => ItemType::Textarea,
            'required' => $required,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkbox(string $titleAr, string $titleEn, bool $required = true): array
    {
        return [
            'title_ar' => $titleAr,
            'title_en' => $titleEn,
            'type' => ItemType::Checkbox,
            'required' => $required,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function templates(): array
    {
        return [
            // -----------------------------------------------------------------
            // Saudi Arabia (5)
            // -----------------------------------------------------------------
            $this->pack(
                Market::Sa,
                'vat',
                'مستندات إقرار ضريبة القيمة المضافة (شهري/ربع سنوي)',
                'VAT return documents (monthly / quarterly)',
                'قائمة المستندات المطلوبة لإعداد إقرار ضريبة القيمة المضافة. عدّلها حسب حالة كل عميل.',
                'Checklist needed to prepare the VAT return. Adjust it for each client.',
                [
                    $this->file('فواتير المبيعات', 'Sales invoices'),
                    $this->file('فواتير المشتريات', 'Purchase invoices'),
                    $this->file('الفواتير الإلكترونية الصادرة', 'Issued e-invoices'),
                    $this->file('كشف الحساب البنكي', 'Bank statement', maxFiles: 3),
                    $this->file('ملخص المبيعات والمشتريات', 'Sales and purchases summary', maxFiles: 2),
                    $this->file('إشعارات دائنة/مدينة', 'Credit and debit notes', required: false),
                    $this->file('الإقرار السابق', 'Previous VAT return', required: false, maxFiles: 1),
                ],
            ),
            $this->pack(
                Market::Sa,
                'zakat',
                'مستندات إقرار الزكاة / ضريبة الدخل',
                'Zakat and income tax return documents',
                'المستندات اللازمة لإعداد إقرار الزكاة وضريبة الدخل السنوي.',
                'Documents needed to prepare the annual Zakat and income tax return.',
                [
                    $this->file('القوائم المالية', 'Financial statements'),
                    $this->file('ميزان المراجعة', 'Trial balance'),
                    $this->file('كشف الحساب البنكي', 'Bank statements', maxFiles: 10),
                    $this->file('سجل الأصول الثابتة', 'Fixed asset register'),
                    $this->file('جرد المخزون', 'Inventory count', required: false),
                    $this->file('القروض والتسهيلات', 'Loans and credit facilities', required: false),
                    $this->file('معاملات الأطراف ذات العلاقة', 'Related-party transactions', required: false),
                    $this->file('السجل التجاري', 'Commercial registration', maxFiles: 1),
                    $this->file('عقد التأسيس وهيكل الملكية', 'Articles of association and ownership structure', required: false),
                ],
            ),
            $this->pack(
                Market::Sa,
                'payroll',
                'مستندات الرواتب والتأمينات (GOSI / حماية الأجور)',
                'Payroll and GOSI documents (WPS)',
                'مستندات إعداد مسير الرواتب والالتزام بالتأمينات الاجتماعية وحماية الأجور.',
                'Documents for payroll processing, GOSI and Wage Protection System compliance.',
                [
                    $this->file('كشف الرواتب', 'Payroll register'),
                    $this->file('فاتورة أو شهادة GOSI', 'GOSI invoice or certificate', maxFiles: 2),
                    $this->file('ملف حماية الأجور (WPS)', 'Wage Protection System (WPS) file', maxFiles: 2),
                    $this->file('عقود العمل', 'Employment contracts', required: false),
                    $this->file('الإقامات والهويات', 'Iqamas and IDs', required: false),
                    $this->file('مستحقات نهاية الخدمة والإجازات', 'End-of-service and leave accruals', required: false),
                ],
            ),
            $this->pack(
                Market::Sa,
                'audit',
                'مستندات المراجعة السنوية / القوائم المالية',
                'Annual audit and financial statements documents',
                'قائمة المستندات المطلوبة للمراجعة السنوية وإعداد القوائم المالية.',
                'Documents required for the annual audit and financial statements.',
                [
                    $this->file('ميزان المراجعة', 'Trial balance'),
                    $this->file('دفتر الأستاذ العام', 'General ledger'),
                    $this->file('كشوف الحسابات البنكية', 'Bank statements', maxFiles: 10),
                    $this->file('تأكيدات بنكية', 'Bank confirmations', required: false),
                    $this->file('عقود الإيجار', 'Lease contracts', required: false),
                    $this->file('سجل الأصول الثابتة', 'Fixed asset register'),
                    $this->file('جرد المخزون', 'Inventory count', required: false),
                    $this->file('المصروفات المستحقة', 'Accrued expenses', required: false),
                ],
            ),
            $this->pack(
                Market::Sa,
                'setup',
                'مستندات تأسيس شركة / تعديل السجل التجاري',
                'Company setup and CR amendment documents',
                'المستندات المطلوبة لتأسيس شركة جديدة أو تعديل السجل التجاري.',
                'Documents required to set up a company or amend the commercial registration.',
                [
                    $this->file('السجل التجاري', 'Commercial registration', maxFiles: 1),
                    $this->file('عقد التأسيس', 'Articles of association', maxFiles: 1),
                    $this->file('رخصة البلدية', 'Municipal license', maxFiles: 1),
                    $this->file('هويات الشركاء', 'Partners IDs', maxFiles: 5),
                    $this->file('عقد الإيجار', 'Lease contract', maxFiles: 1),
                    $this->file('شهادة العنوان الوطني', 'National address certificate', required: false, maxFiles: 1),
                ],
            ),

            // -----------------------------------------------------------------
            // Egypt (5)
            // -----------------------------------------------------------------
            $this->pack(
                Market::Eg,
                'vat',
                'مستندات إقرار ضريبة القيمة المضافة',
                'VAT return documents',
                'قائمة المستندات المطلوبة لإعداد إقرار ضريبة القيمة المضافة.',
                'Checklist needed to prepare the VAT return.',
                [
                    $this->file('فواتير المبيعات', 'Sales invoices'),
                    $this->file('فواتير المشتريات', 'Purchase invoices'),
                    $this->file('كشف الحساب البنكي', 'Bank statement', maxFiles: 3),
                    $this->file('ملخص المبيعات والمشتريات', 'Sales and purchases summary', maxFiles: 2),
                    $this->file('الإقرار السابق', 'Previous VAT return', required: false, maxFiles: 1),
                    $this->file('إشعارات دائنة/مدينة', 'Credit and debit notes', required: false),
                ],
            ),
            $this->pack(
                Market::Eg,
                'income',
                'مستندات إقرار ضريبة الدخل / المرتبات',
                'Income tax and payroll return documents',
                'المستندات اللازمة لإعداد إقرار ضريبة الدخل ومسير المرتبات.',
                'Documents needed to prepare the income tax and payroll returns.',
                [
                    $this->file('كشف الرواتب', 'Payroll register'),
                    $this->file('استمارات المرتبات (نماذج 1 و2)', 'Payroll forms (Forms 1 and 2)', maxFiles: 2),
                    $this->file('شهادة التأمينات الاجتماعية', 'Social insurance certificate', maxFiles: 1),
                    $this->file('عقود العمل', 'Employment contracts', required: false),
                    $this->file('كشوف بنكية', 'Bank statements', maxFiles: 6),
                    $this->file('إيصالات ومستندات المصروفات', 'Expense receipts and supporting documents', required: false),
                ],
            ),
            $this->pack(
                Market::Eg,
                'audit',
                'مستندات القوائم المالية / المراجعة السنوية',
                'Financial statements and annual audit documents',
                'قائمة المستندات المطلوبة لإعداد القوائم المالية والمراجعة السنوية.',
                'Documents required for the annual financial statements and audit.',
                [
                    $this->file('ميزان المراجعة', 'Trial balance'),
                    $this->file('دفتر الأستاذ', 'General ledger'),
                    $this->file('كشوف بنكية', 'Bank statements', maxFiles: 10),
                    $this->file('تأكيدات بنكية', 'Bank confirmations', required: false),
                    $this->file('سجل الأصول الثابتة', 'Fixed asset register'),
                    $this->file('جرد المخزون', 'Inventory count', required: false),
                    $this->file('العقود', 'Contracts', required: false),
                ],
            ),
            $this->pack(
                Market::Eg,
                'e_invoicing',
                'مستندات منظومة الفاتورة الإلكترونية (ETA)',
                'ETA e-invoicing documents',
                'المستندات والبيانات المطلوبة للانضمام إلى منظومة الفاتورة الإلكترونية المصرية.',
                'Documents and data needed to onboard to the Egyptian e-invoicing system (ETA).',
                [
                    $this->file('تصدير الفواتير الإلكترونية', 'E-invoice export', maxFiles: 5),
                    $this->file('بيانات العملاء', 'Customer data', maxFiles: 3),
                    $this->file('بيانات الأصناف والأكواد', 'Item and code data', maxFiles: 3),
                    $this->file('شهادة التوقيع الإلكتروني (إن وجدت)', 'E-signature certificate (if any)', required: false, maxFiles: 1),
                ],
            ),
            $this->pack(
                Market::Eg,
                'setup',
                'مستندات تأسيس شركة / ملف ضريبي',
                'Company setup and tax file documents',
                'المستندات المطلوبة لتأسيس شركة أو استكمال الملف الضريبي.',
                'Documents required to set up a company or complete the tax file.',
                [
                    $this->file('السجل التجاري', 'Commercial registration', maxFiles: 1),
                    $this->file('البطاقة الضريبية', 'Tax card', maxFiles: 1),
                    $this->file('عقد التأسيس', 'Articles of association', maxFiles: 1),
                    $this->file('هويات الشركاء', 'Partners IDs', maxFiles: 5),
                    $this->file('عقد الإيجار أو التمكين', 'Lease or tenancy contract', maxFiles: 1),
                    $this->file('شهادة التأمينات', 'Social insurance certificate', required: false, maxFiles: 1),
                ],
            ),

            // -----------------------------------------------------------------
            // General (2)
            // -----------------------------------------------------------------
            $this->pack(
                Market::General,
                'onboarding',
                'مستندات تأسيس التعامل / التعاقد',
                'Client onboarding and contracting documents',
                'المستندات الأساسية لبدء التعامل مع عميل جديد وتوقيع عقد الخدمات.',
                'Core documents to onboard a new client and sign the engagement contract.',
                [
                    $this->textarea('بيانات العميل (الاسم، النشاط، العنوان)', 'Client details (name, activity, address)'),
                    $this->file('الهوية', 'ID', maxFiles: 2),
                    $this->file('السجل التجاري', 'Commercial registration', required: false, maxFiles: 1),
                    $this->file('إثبات العنوان', 'Address proof', required: false, maxFiles: 1),
                    $this->file('العقود', 'Contracts', required: false),
                    $this->file('كشف بنكي', 'Bank statement', required: false, maxFiles: 3),
                    $this->checkbox('أقر بصحة البيانات والمستندات المقدمة', 'I confirm the details and documents provided are accurate'),
                ],
            ),
            $this->pack(
                Market::General,
                'finance',
                'مستندات قرض / منحة',
                'Loan and grant documents',
                'المستندات المطلوبة لدراسة طلب قرض أو منحة تمويلية.',
                'Documents required to assess a loan or grant application.',
                [
                    $this->file('القوائم المالية', 'Financial statements'),
                    $this->file('كشوف بنكية', 'Bank statements', maxFiles: 10),
                    $this->file('خطة الأعمال', 'Business plan', maxFiles: 2),
                    $this->file('السجل التجاري', 'Commercial registration', maxFiles: 1),
                    $this->file('هويات الشركاء', 'Partners IDs', maxFiles: 5),
                    $this->file('كشف التدفقات النقدية', 'Cash flow statement', required: false),
                ],
            ),
        ];
    }
}
