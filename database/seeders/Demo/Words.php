<?php

namespace Database\Seeders\Demo;

use Faker\Generator;

/**
 * Names and text for demo data in Arabic or English, so a company reads
 * like a real one in its own language.
 */
class Words
{
    private const AR = [
        'departments' => ['الهندسة', 'التسويق', 'المبيعات', 'الموارد البشرية', 'المالية', 'خدمة العملاء', 'العمليات'],
        'teams' => ['فريق الواجهة', 'فريق الخوادم', 'فريق التصميم', 'فريق المحتوى', 'فريق الجودة'],
        'projects' => ['تطبيق الجوال', 'الموقع الجديد', 'حملة رمضان', 'بوابة العملاء', 'نظام الفواتير', 'تحسين الأداء', 'متجر إلكتروني', 'لوحة التقارير', 'تطبيق الموظفين', 'منصة التدريب', 'الهوية البصرية', 'خدمة الرسائل'],
        'labels' => ['عاجل', 'واجهة', 'خادم', 'تصميم', 'عميل'],
        'jobs' => ['المدير التنفيذي', 'مدير العمليات', 'مدير مشروع', 'مطور واجهات', 'مطور خوادم', 'مصمم', 'محلل أعمال', 'مختبر جودة', 'مسوق رقمي', 'مستشار'],
        'verbs' => ['تصميم', 'مراجعة', 'إصلاح', 'تحديث', 'إضافة', 'اختبار', 'تجهيز', 'توثيق'],
        'things' => ['صفحة الدخول', 'شاشة الدفع', 'تقرير المبيعات', 'إشعارات البريد', 'لوحة التحكم', 'صفحة الأسعار', 'واجهة البحث', 'إعدادات الحساب', 'ملف العميل', 'الفواتير الشهرية', 'قاعدة البيانات', 'نموذج التسجيل'],
        'meetings' => ['اجتماع الفريق الأسبوعي', 'مراجعة السبرنت', 'تخطيط السبرنت', 'عرض للعميل', 'مراجعة التصميم', 'اجتماع المتابعة'],
        'rooms' => ['قاعة الاجتماعات الكبرى', 'غرفة النيل', 'الطابق الثالث'],
        'general' => 'عام',
        'files' => ['خطة المشروع.pdf', 'العقد.docx', 'الميزانية.xlsx', 'العرض التقديمي.pptx', 'ملاحظات الاجتماع.txt', 'الشعار.png'],
        'messages' => ['صباح الخير يا فريق', 'تم رفع النسخة الجديدة على بيئة الاختبار', 'محتاجين نراجع التصميم قبل الخميس', 'تمام، هبدأ فيها النهارده', 'في مشكلة في صفحة الدفع، حد يبص عليها؟', 'العميل وافق على العرض', 'خلصت المراجعة وسبت ملاحظات', 'الاجتماع اتأجل لبكرة الساعة 11', 'شكرًا على المجهود', 'ممكن نحدد موعد نتكلم فيه؟'],
    ];

    private const EN = [
        'departments' => ['Engineering', 'Marketing', 'Sales', 'People', 'Finance', 'Customer Success', 'Operations'],
        'teams' => ['Frontend', 'Backend', 'Design', 'Content', 'QA'],
        'projects' => ['Mobile App', 'Website Relaunch', 'Spring Campaign', 'Customer Portal', 'Billing System', 'Performance Push', 'Online Store', 'Reporting Dashboard', 'Employee App', 'Training Platform', 'Brand Refresh', 'Messaging Service'],
        'labels' => ['urgent', 'frontend', 'backend', 'design', 'client'],
        'jobs' => ['CEO', 'Head of Operations', 'Project Manager', 'Frontend Developer', 'Backend Developer', 'Designer', 'Business Analyst', 'QA Engineer', 'Digital Marketer', 'Consultant'],
        'verbs' => ['Design', 'Review', 'Fix', 'Update', 'Add', 'Test', 'Prepare', 'Document'],
        'things' => ['the sign-in page', 'the checkout screen', 'the sales report', 'email notifications', 'the dashboard', 'the pricing page', 'search', 'account settings', 'the customer profile', 'monthly invoices', 'the database schema', 'the sign-up form'],
        'meetings' => ['Weekly team sync', 'Sprint review', 'Sprint planning', 'Client demo', 'Design review', 'Follow-up'],
        'rooms' => ['Main boardroom', 'Nile room', 'Third floor'],
        'general' => 'general',
        'files' => ['Project plan.pdf', 'Contract.docx', 'Budget.xlsx', 'Pitch deck.pptx', 'Meeting notes.txt', 'Logo.png'],
        'messages' => ['Morning team', 'The new build is on staging', 'We need to review the design before Thursday', 'Sure, I will start on it today', 'Something is off on the checkout page, can someone look?', 'The client approved the proposal', 'Review done, I left comments', 'The meeting moved to tomorrow at 11', 'Thanks for the effort', 'Can we find a time to talk?'],
    ];

    /**
     * @param  array<string, array<int, string>|string>  $words
     */
    private function __construct(private array $words) {}

    public static function for(string $locale): self
    {
        return new self($locale === 'ar' ? self::AR : self::EN);
    }

    /** @return array<int, string> */
    public function departments(): array
    {
        return $this->list('departments');
    }

    /** @return array<int, string> */
    public function teams(): array
    {
        return $this->list('teams');
    }

    /** @return array<int, string> */
    public function projects(): array
    {
        return $this->list('projects');
    }

    /** @return array<int, string> */
    public function labels(): array
    {
        return $this->list('labels');
    }

    public function jobTitle(int $n): string
    {
        return $this->nth('jobs', $n);
    }

    public function task(Generator $faker): string
    {
        return $this->any($faker, 'verbs').' '.$this->any($faker, 'things');
    }

    public function sentence(Generator $faker): string
    {
        return implode(' ', [$this->message($faker), $this->message($faker)]);
    }

    public function message(Generator $faker): string
    {
        return $this->any($faker, 'messages');
    }

    public function meeting(int $n): string
    {
        return $this->nth('meetings', $n);
    }

    public function room(): string
    {
        return $this->nth('rooms', mt_rand(0, 2));
    }

    public function generalRoom(): string
    {
        return $this->list('general')[0];
    }

    public function fileName(int $n): string
    {
        return $this->nth('files', $n);
    }

    private function any(Generator $faker, string $key): string
    {
        $list = $this->list($key);

        return $list[$faker->numberBetween(0, count($list) - 1)];
    }

    /** @return array<int, string> */
    private function list(string $key): array
    {
        $list = $this->words[$key];

        return is_array($list) ? $list : [$list];
    }

    private function nth(string $key, int $n): string
    {
        $list = $this->list($key);

        return $list[$n % count($list)];
    }
}
