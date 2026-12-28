@extends('layouts.public')

@section('title', 'سياسة الخصوصية | مركز البركة الطبي')
@section('meta_description', 'سياسة الخصوصية وحماية بيانات المرضى في مركز البركة الطبي — القاهرة والجيزة.')

@section('content')
    <div class="bg-surface-card rounded-xl border border-outline p-6 flex flex-col gap-4 max-w-3xl mx-auto w-full">
        <h1 class="font-headline text-2xl font-extrabold text-on-surface">سياسة الخصوصية وحماية البيانات</h1>
        <p class="text-sm text-on-surface-subtle leading-relaxed">
            يلتزم مركز البركة الطبي بحماية خصوصية بيانات المرضى والمراجعين وعدم استخدامها إلا للأغراض الطبية والتنظيمية المتعلقة بالخدمة.
        </p>
        <h2 class="font-title text-base font-bold text-on-surface">ما البيانات التي نجمعها؟</h2>
        <ul class="list-disc list-inside text-sm text-on-surface-subtle space-y-1">
            <li>الاسم ورقم الموبايل لتسجيل وتأكيد مواعيد الكشف أو التحاليل.</li>
            <li>العنوان بالتفصيل في حالة طلب خدمة السحب المنزلي فقط.</li>
            <li>الملاحظات الطبية أو الإدارية التي يضيفها المريض اختيارياً لتسهيل الخدمة.</li>
        </ul>
        <h2 class="font-title text-base font-bold text-on-surface">كيف نستخدم البيانات؟</h2>
        <p class="text-sm text-on-surface-subtle leading-relaxed">
            تُستخدم البيانات للتواصل عبر الهاتف أو واتساب لتأكيد الموعد وتنظيم الدخول بالعيادات أو تنسيق زيارة السحب المنزلي، ولا تتم مشاركتها مع أي أطراف خارجية غير مصرح لها.
        </p>
    </div>
@endsection
