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
        'keys' => ['APP', 'WEB', 'RMD', 'PRT', 'INV', 'PRF', 'SHP', 'DSH', 'EMP', 'TRN', 'BRD', 'MSG'],
        'labels' => ['عاجل', 'واجهة', 'خادم', 'تصميم', 'عميل'],
        'jobs' => ['المدير التنفيذي', 'مدير العمليات', 'مدير مشروع', 'مطور واجهات', 'مطور خوادم', 'مصمم', 'محلل أعمال', 'مختبر جودة', 'مسوق رقمي', 'مستشار'],
        'verbs' => ['تصميم', 'مراجعة', 'إصلاح', 'تحديث', 'إضافة', 'اختبار', 'تجهيز', 'توثيق'],
        'things' => ['صفحة الدخول', 'شاشة الدفع', 'تقرير المبيعات', 'إشعارات البريد', 'لوحة التحكم', 'صفحة الأسعار', 'واجهة البحث', 'إعدادات الحساب', 'ملف العميل', 'الفواتير الشهرية', 'قاعدة البيانات', 'نموذج التسجيل'],
        'meetings' => ['اجتماع الفريق الأسبوعي', 'مراجعة السبرنت', 'تخطيط السبرنت', 'عرض للعميل', 'مراجعة التصميم', 'اجتماع المتابعة'],
        'rooms' => ['قاعة الاجتماعات الكبرى', 'غرفة النيل', 'الطابق الثالث'],
        'general' => 'عام',
        'files' => ['خطة المشروع.pdf', 'العقد.docx', 'الميزانية.xlsx', 'العرض التقديمي.pptx', 'ملاحظات الاجتماع.txt', 'الشعار.png'],
        'notes' => ['مراجعة مع الفريق', 'إصلاحات بعد الاختبار', 'شغل على التصميم', 'مكالمة مع العميل', 'كتابة الكود', 'تجهيز النسخة'],
        'clients' => ['مجموعة النخيل', 'شركة الواحة للتجارة', 'مستشفى الأمل', 'مدارس المستقبل', 'مكتب الهندسة الحديثة', 'مطاعم السنبلة'],
        'milestones' => ['النسخة التجريبية', 'الإطلاق الأول', 'تسليم المرحلة الثانية'],
        'goals' => ['إنهاء صفحات الدفع', 'تجهيز النسخة التجريبية للعميل', 'إصلاح الأخطاء المفتوحة', 'تحسين سرعة الصفحات', 'إطلاق التقارير الجديدة', 'تسليم التصميمات النهائية'],
        'comments' => ['تمام، هبص عليها النهارده', 'رفعت التعديل، ياريت تراجعه', 'في حاجة مش واضحة في المطلوب هنا', 'خلصت الجزء الأول وفاضل الاختبار', 'ممكن نأجلها للسبرنت الجاي؟', 'جربتها على الموبايل وشغالة كويس', 'محتاجين رأي العميل قبل ما نكمل', 'لقيت سبب المشكلة وهصلحها بكرة'],
        'agenda' => ['اللي اتعمل الأسبوع اللي فات', 'المشاكل اللي موقفانا', 'خطة الأسبوع الجاي', 'أسئلة العميل', 'توزيع المهام'],
        'actions' => ['إرسال العرض المعدل للعميل', 'تحديث خطة المشروع', 'مراجعة التصميم مع الفريق', 'تجهيز بيئة الاختبار', 'كتابة ملخص للإدارة'],
        'roles' => [['محاسب', 'يرى التقارير ويعتمد ساعات العمل ويدير العملاء'], ['منسق مشاريع', 'ينشئ المشاريع ويرى كل المشاريع ويدير الفرق والاجتماعات']],
        'folders' => ['العقود', 'التصميمات', 'التقارير الشهرية'],
        'messages' => ['صباح الخير يا فريق', 'تم رفع النسخة الجديدة على بيئة الاختبار', 'محتاجين نراجع التصميم قبل الخميس', 'تمام، هبدأ فيها النهارده', 'في مشكلة في صفحة الدفع، حد يبص عليها؟', 'العميل وافق على العرض', 'خلصت المراجعة وسبت ملاحظات', 'الاجتماع اتأجل لبكرة الساعة 11', 'شكرًا على المجهود', 'ممكن نحدد موعد نتكلم فيه؟'],
    ];

    private const EN = [
        'departments' => ['Engineering', 'Marketing', 'Sales', 'People', 'Finance', 'Customer Success', 'Operations'],
        'teams' => ['Frontend', 'Backend', 'Design', 'Content', 'QA'],
        'projects' => ['Mobile App', 'Website Relaunch', 'Spring Campaign', 'Customer Portal', 'Billing System', 'Performance Push', 'Online Store', 'Reporting Dashboard', 'Employee App', 'Training Platform', 'Brand Refresh', 'Messaging Service'],
        'keys' => ['APP', 'WEB', 'CMP', 'PRT', 'BIL', 'PRF', 'SHP', 'DSH', 'EMP', 'TRN', 'BRD', 'MSG'],
        'labels' => ['urgent', 'frontend', 'backend', 'design', 'client'],
        'jobs' => ['CEO', 'Head of Operations', 'Project Manager', 'Frontend Developer', 'Backend Developer', 'Designer', 'Business Analyst', 'QA Engineer', 'Digital Marketer', 'Consultant'],
        'verbs' => ['Design', 'Review', 'Fix', 'Update', 'Add', 'Test', 'Prepare', 'Document'],
        'things' => ['the sign-in page', 'the checkout screen', 'the sales report', 'email notifications', 'the dashboard', 'the pricing page', 'search', 'account settings', 'the customer profile', 'monthly invoices', 'the database schema', 'the sign-up form'],
        'meetings' => ['Weekly team sync', 'Sprint review', 'Sprint planning', 'Client demo', 'Design review', 'Follow-up'],
        'rooms' => ['Main boardroom', 'Nile room', 'Third floor'],
        'general' => 'general',
        'files' => ['Project plan.pdf', 'Contract.docx', 'Budget.xlsx', 'Pitch deck.pptx', 'Meeting notes.txt', 'Logo.png'],
        'notes' => ['Review with the team', 'Fixes after testing', 'Design work', 'Call with the client', 'Coding', 'Getting the build ready'],
        'clients' => ['Palm Group', 'Oasis Trading', 'Hope Clinic', 'Future Schools', 'Modern Engineering', 'Golden Wheat Kitchens'],
        'milestones' => ['Beta', 'First launch', 'Phase two handover'],
        'goals' => ['Finish the checkout pages', 'Get the beta ready for the client', 'Close the open bugs', 'Make the pages faster', 'Ship the new reports', 'Hand over the final designs'],
        'comments' => ['On it today', 'Pushed the change, please review', 'Something is unclear in what we need here', 'First part done, testing is left', 'Can we move this to the next sprint?', 'Tried it on mobile and it works', 'We need the client to weigh in before we go on', 'Found the cause, fixing it tomorrow'],
        'agenda' => ['What we did last week', 'What is blocking us', 'Plan for next week', 'Questions from the client', 'Who takes what'],
        'actions' => ['Send the revised proposal to the client', 'Update the project plan', 'Go over the design with the team', 'Set up the test environment', 'Write a summary for management'],
        'roles' => [['Accountant', 'Sees reports, approves timesheets and manages clients'], ['Project coordinator', 'Creates projects, sees every project and runs teams and meetings']],
        'folders' => ['Contracts', 'Designs', 'Monthly reports'],
        'messages' => ['Morning team', 'The new build is on staging', 'We need to review the design before Thursday', 'Sure, I will start on it today', 'Something is off on the checkout page, can someone look?', 'The client approved the proposal', 'Review done, I left comments', 'The meeting moved to tomorrow at 11', 'Thanks for the effort', 'Can we find a time to talk?'],
    ];

    /**
     * @param  array<string, array<int, string|array<int, string>>|string>  $words
     */
    private function __construct(private array $words, private string $locale) {}

    public static function for(string $locale): self
    {
        return new self($locale === 'ar' ? self::AR : self::EN, $locale);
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

    /** A short code for the nth project, like APP. */
    public function projectKey(int $n): string
    {
        return $this->nth('keys', $n);
    }

    public function timeNote(Generator $faker): string
    {
        return $this->any($faker, 'notes');
    }

    public function client(int $n): string
    {
        return $this->nth('clients', $n);
    }

    public function milestone(int $n): string
    {
        return $this->nth('milestones', $n);
    }

    public function sprintGoal(int $n): string
    {
        return $this->nth('goals', $n);
    }

    public function sprintName(int $n): string
    {
        return ($this->locale === 'ar' ? 'سبرنت ' : 'Sprint ').$n;
    }

    public function comment(Generator $faker): string
    {
        return $this->any($faker, 'comments');
    }

    /** @return array<int, string> */
    public function agenda(): array
    {
        return $this->list('agenda');
    }

    public function actionItem(int $n): string
    {
        return $this->nth('actions', $n);
    }

    /** @return array<int, array{0: string, 1: string}> */
    public function customRoles(): array
    {
        /** @var array<int, array{0: string, 1: string}> $roles */
        $roles = $this->words['roles'];

        return $roles;
    }

    public function folder(int $n): string
    {
        return $this->nth('folders', $n);
    }

    /**
     * Public holidays as [month, day, days, name]: Egypt's fixed ones in
     * Arabic, a short winter break in English.
     *
     * @return list<array{0: int, 1: int, 2: int, 3: string}>
     */
    public function holidays(): array
    {
        return $this->locale === 'ar' ? [
            [1, 7, 1, 'عيد الميلاد المجيد'],
            [1, 25, 1, 'عيد الشرطة'],
            [4, 25, 1, 'عيد تحرير سيناء'],
            [5, 1, 1, 'عيد العمال'],
            [6, 30, 1, 'ذكرى 30 يونيو'],
            [7, 23, 1, 'عيد ثورة 23 يوليو'],
            [10, 6, 1, 'عيد القوات المسلحة'],
        ] : [
            [1, 1, 1, 'New Year’s Day'],
            [5, 1, 1, 'Labour Day'],
            [12, 24, 3, 'Winter break'],
        ];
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

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [$list];
    }

    private function nth(string $key, int $n): string
    {
        $list = $this->list($key);

        return $list[$n % count($list)];
    }
}
