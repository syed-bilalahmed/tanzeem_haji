<?php
include 'config.php';
include 'header.php';
?>

<style>
/* Clean & Simple Jameel Noori Nastaleeq UI */
.details-wrapper {
    font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', 'Segoe UI', serif !important;
    color: #1e293b;
}

.details-wrapper h1, 
.details-wrapper h2, 
.details-wrapper h3, 
.details-wrapper h4, 
.details-wrapper h5, 
.details-wrapper h6,
.details-wrapper p,
.details-wrapper div,
.details-wrapper li {
    font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', 'Segoe UI', serif !important;
}

.hero-clean {
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
    color: white;
    border-radius: 16px;
    padding: 30px 20px;
    box-shadow: 0 4px 15px rgba(2, 132, 199, 0.15);
}

.clean-card {
    background: #ffffff;
    border: 2px solid #e2e8f0;
    border-radius: 16px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.03);
}

.clean-box-blue {
    background: #f0f9ff;
    border: 2px solid #bae6fd;
    border-radius: 12px;
    padding: 20px;
}

.clean-box-green {
    background: #f0fdf4;
    border: 2px solid #bbf7d0;
    border-radius: 12px;
    padding: 20px;
}

.clean-box-gold {
    background: #fffbeb;
    border: 2px solid #fde68a;
    border-radius: 12px;
    padding: 20px;
}

.num-font {
    font-family: 'Outfit', 'Segoe UI', sans-serif !important;
    font-weight: 800;
}

@media print {
    .no-print, .sidebar, .mobile-toggle, .sidebar-overlay { display: none !important; }
    body, .main-wrapper, .content-wrapper, .container {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        background: #fff !important;
        overflow: visible !important;
    }
    .clean-card {
        box-shadow: none !important;
        border: 1px solid #ccc !important;
        page-break-inside: avoid !important;
    }
}
</style>

<div class="container py-3 details-wrapper" dir="rtl">
    <!-- Top Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 no-print">
        <a href="dashboard.php" onclick="return tanzeemGoBack('dashboard.php', event)" class="btn btn-outline-secondary rounded-pill px-4"><i class="fas fa-arrow-left me-2"></i> ڈیش بورڈ (Dashboard)</a>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-danger rounded-pill px-4 shadow-sm"><i class="fas fa-file-pdf me-2"></i> پرنٹ / PDF ڈاؤن لوڈ کریں</button>
    </div>

    <!-- Clean Header Banner -->
    <div class="hero-clean mb-4 text-center">
        <h1 class="fw-bold mb-2" style="font-size: 2.8rem;">تنظیم اولادِ حضرت حاجی بہادرؒ کوہاٹ</h1>
        <h3 class="fw-normal text-white-50 mb-0" style="font-size: 1.8rem;">مالیاتی سافٹ ویئر کی آسان تصویری رہنمائی و اصول</h3>
    </div>

    <!-- Card 1: System Purpose -->
    <div class="clean-card">
        <h2 class="fw-bold text-primary border-bottom pb-2 mb-3" style="font-size: 2.2rem;">
            <i class="fas fa-info-circle me-2"></i> ۱. سافٹ ویئر کا بنیادی مقصد
        </h2>
        <p class="fs-4 leading-relaxed mb-3">
            یہ سافٹ ویئر تنظیم کے تمام مالیاتی حساب کتاب، چندہ جات کی وصولی، دکانوں کے کرائے اور ملازمین کی تنخواہوں کو مکمل شفافیت کے ساتھ محفوظ رکھنے کے لیے بنایا گیا ہے۔
        </p>
        <div class="row text-center g-3">
            <div class="col-md-4">
                <div class="p-3 bg-light rounded-3 border">
                    <h3 class="fw-bold text-primary mb-1" style="font-size: 1.8rem;">۱۰۰٪ شفافیت</h3>
                    <p class="fs-5 text-muted mb-0">تمام آمدن و اخراجات ہر وقت صاف سامنے رہتے ہیں۔</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 bg-light rounded-3 border">
                    <h3 class="fw-bold text-success mb-1" style="font-size: 1.8rem;">خودکار حساب</h3>
                    <p class="fs-5 text-muted mb-0">تمام جمع تفریق کمپیوٹر خود بغیر کسی غلطی کے کرتا ہے۔</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 bg-light rounded-3 border">
                    <h3 class="fw-bold text-dark mb-1" style="font-size: 1.8rem;">محفوظ ریکارڈ</h3>
                    <p class="fs-5 text-muted mb-0">اگلے ۲۵ تا ۵۰ سالوں کا پورا ریکارڈ ایک کلک پر دستیاب ہے۔</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 2: Simple Step-by-Step Flowchart -->
    <div class="clean-card">
        <h2 class="fw-bold text-success border-bottom pb-2 mb-3" style="font-size: 2.2rem;">
            <i class="fas fa-route me-2"></i> ۲. ڈیٹا کا آسان بہاؤ (طریقہ کار)
        </h2>
        <div class="row text-center g-3">
            <div class="col-md-3">
                <div class="clean-box-blue h-100">
                    <div class="fs-1 text-primary mb-1">📥</div>
                    <h3 class="fw-bold text-primary mb-1" style="font-size: 1.6rem;">۱. رقم کا آنا</h3>
                    <p class="fs-5 text-muted mb-0">چندہ، دکان کا کرایہ یا انکم کی اینٹری۔</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="clean-box-gold h-100">
                    <div class="fs-1 text-warning mb-1">🏛️</div>
                    <h3 class="fw-bold text-dark mb-1" style="font-size: 1.6rem;">۲. ۵ فنڈز میں تقسیم</h3>
                    <p class="fs-5 text-muted mb-0">درگاہ، قبرستان، مسجد، عرس اور کیش۔</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="clean-box-blue h-100">
                    <div class="fs-1 text-info mb-1">🔄</div>
                    <h3 class="fw-bold text-info mb-1" style="font-size: 1.6rem;">۳. پچھلا بقایا</h3>
                    <p class="fs-5 text-muted mb-0">پچھلے مہینے کی بچت اگلے مہینے خود منتقل۔</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="clean-box-green h-100">
                    <div class="fs-1 text-success mb-1">📊</div>
                    <h3 class="fw-bold text-success mb-1" style="font-size: 1.6rem;">۴. سالانہ رپورٹ</h3>
                    <p class="fs-5 text-muted mb-0">صرف خالص آمدن و اخراجات کی حتمی رپورٹ۔</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 3: Master Summary Math Rule & Single Unified Example -->
    <div class="clean-card" style="border: 2px solid #0284c7;">
        <h2 class="fw-bold text-primary border-bottom pb-2 mb-3" style="font-size: 2.2rem;">
            <i class="fas fa-calculator me-2"></i> ۳. ایک ہی مثال سے پورا حساب سمجھیں (Single Master Example)
        </h2>

        <!-- Golden Rule Box -->
        <div class="clean-box-gold mb-4">
            <h3 class="fw-bold text-dark mb-2" style="font-size: 1.8rem;"><i class="fas fa-star text-warning me-2"></i> بنیادی اصول (Golden Accounting Rule):</h3>
            <p class="fs-4 text-dark mb-0 leading-relaxed">
                فرض کریں ہمارے پاس <strong>پچھلا بچا پیسہ Rs 20,000</strong> ہے۔ اس مہینے <strong>نئی آمدن Rs 100,000</strong> آئی اور <strong>اخراجات Rs 40,000</strong> ہوئے۔ اب دیکھنا یہ ہے کہ یہ ایک ہی ڈیٹا ۵ فنڈز اور سالانہ رپورٹ میں کیسے ظاہر ہوتا ہے!
            </p>
        </div>

        <!-- Single Example 3 Cards -->
        <div class="row g-3 text-center align-items-stretch mb-3">
            <!-- Step 1: Incoming Data -->
            <div class="col-md-4">
                <div class="clean-box-blue h-100">
                    <h3 class="fw-bold text-primary mb-2" style="font-size: 1.6rem;">۱. کل آمدن (Income)</h3>
                    <div class="fs-5 text-muted mb-1">پچھلا بچا (Carry Over): <span class="num-font">Rs 20,000</span></div>
                    <div class="fs-4 fw-bold text-success mb-1">نئی تازہ آمدن: <span class="num-font">Rs 100,000</span></div>
                    <hr class="my-2">
                    <div class="fs-4 fw-bold text-primary">کل آمدن مع پچھلا: <span class="num-font">Rs 120,000</span></div>
                </div>
            </div>

            <!-- Step 2: Expenses -->
            <div class="col-md-4">
                <div class="clean-box-green h-100">
                    <h3 class="fw-bold text-danger mb-2" style="font-size: 1.6rem;">۲. کل اخراجات (Expenses)</h3>
                    <div class="fs-4 text-danger my-3 fw-bold">کل اخراجات: <span class="num-font">Rs 40,000</span></div>
                    <p class="fs-5 text-muted mb-0">(تمام ۵ فنڈز کے اخراجات کا مجموعہ)</p>
                </div>
            </div>

            <!-- Step 3: Result -->
            <div class="col-md-4">
                <div class="p-3 bg-dark text-white rounded-3 h-100">
                    <h3 class="fw-bold text-warning mb-2" style="font-size: 1.6rem;">۳. فائنل بچت (Net Balance)</h3>
                    <div class="fs-5 text-white-50">خالص بچت (۱۰۰k - ۴۰k): <span class="num-font text-success">Rs 60,000</span></div>
                    <hr class="my-2 border-secondary">
                    <div class="fs-3 fw-bold text-warning">کل نقد رقم ہاتھ میں: <span class="num-font">Rs 80,000</span></div>
                    <div class="fs-6 text-white-50">(۲۰,۰۰۰ پچھلا + ۶۰,۰۰۰ نئی بچت)</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 4: 5 Funds Detailed Breakdown with the SAME Single Dataset -->
    <div class="clean-card" style="border: 2px solid #6f42c1;">
        <h2 class="fw-bold border-bottom pb-2 mb-3" style="color: #6f42c1; font-size: 2.2rem;">
            <i class="fas fa-boxes me-2"></i> ۴. اسی ایک ڈیٹا کی ۵ فنڈز میں تقسیم (5 Funds Breakdown)
        </h2>
        
        <p class="fs-4 leading-relaxed mb-4">
            اب اوپر دیے گئے <strong>اسی ایک مثال (نئی آمدن ۱,۰۰,۰۰۰ روپے اور اخراجات ۴۰,۰۰۰ روپے)</strong> کو ۵ الگ الگ فنڈز کی ٹیبل میں دیکھیں:
        </p>

        <!-- Transposed Matrix Table (Total Cash Pool on Right, 4 Funds Breakdown to Left) -->
        <h3 class="fw-bold text-dark mb-3" style="font-size: 1.8rem;"><i class="fas fa-th me-2 text-primary"></i> آسان ترین میٹروکس ٹیبل (کوئیک ویو - Quick Matrix View):</h3>
        <div class="table-responsive mb-4">
            <table class="table table-bordered border-dark text-center align-middle fs-5">
                <thead class="bg-dark text-white fw-bold">
                    <tr>
                        <th class="text-start ps-3" style="width:25%;">تفصیلات (Account Metrics)</th>
                        <th style="width:17%; background-color:#0d6efd !important; font-size:1.15em;">کل نقد رقم (Total Cash)</th>
                        <th style="width:14.5%;">درگاہ فنڈ</th>
                        <th style="width:14.5%;">قبرستان فنڈ</th>
                        <th style="width:14.5%;">مسجد فنڈ</th>
                        <th style="width:14.5%;">عرس فنڈ</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="fw-bold text-start ps-3 bg-light">۱. سابقہ بقایا (Starting)</td>
                        <td class="num-font fw-bold bg-primary text-white" style="font-size:1.1em;">Rs 20,000</td>
                        <td class="num-font">Rs 10,000</td>
                        <td class="num-font">Rs 5,000</td>
                        <td class="num-font">Rs 5,000</td>
                        <td class="num-font">Rs 0</td>
                    </tr>
                    <tr class="table-success">
                        <td class="fw-bold text-start ps-3 text-success">۲. تازہ خالص آمدن (Fresh Inc)</td>
                        <td class="num-font fw-bold text-success" style="font-size: 1.15em; background-color:#d1e7dd !important;">Rs 100,000</td>
                        <td class="num-font text-success">Rs 50,000</td>
                        <td class="num-font text-success">Rs 20,000</td>
                        <td class="num-font text-success">Rs 20,000</td>
                        <td class="num-font text-success">Rs 10,000</td>
                    </tr>
                    <tr class="table-danger">
                        <td class="fw-bold text-start ps-3 text-danger">۳. کل اخراجات (Expenses)</td>
                        <td class="num-font fw-bold text-danger" style="font-size: 1.15em; background-color:#f8d7da !important;">Rs 40,000</td>
                        <td class="num-font text-danger">Rs 20,000</td>
                        <td class="num-font text-danger">Rs 10,000</td>
                        <td class="num-font text-danger">Rs 5,000</td>
                        <td class="num-font text-danger">Rs 5,000</td>
                    </tr>
                    <tr class="table-primary fw-bold" style="font-size: 1.15em; border-top: 2.5px solid #000;">
                        <td class="text-start ps-3 text-primary">۴. حتمی میزان (Net Balance)</td>
                        <td class="num-font text-primary fw-bold" style="font-size: 1.25em; background-color:#0d6efd !important; color:#fff !important;">Rs 80,000</td>
                        <td class="num-font text-primary">Rs 40,000</td>
                        <td class="num-font text-primary">Rs 15,000</td>
                        <td class="num-font text-primary">Rs 20,000</td>
                        <td class="num-font text-primary">Rs 5,000</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="clean-box-gold mt-3">
            <h4 class="fw-bold text-dark mb-1" style="font-size: 1.5rem;"><i class="fas fa-check-circle text-success me-2"></i> غور فرمائیں (اسی ایک مثال کا نتیجہ):</h4>
            <p class="fs-4 text-dark mb-0">
                تمام ۵ فنڈز کا الگ الگ حساب ملا کر <strong>نئی خالص آمدن بالکل ۱,۰۰,۰۰۰ روپے</strong> بنتی ہے، <strong>اخراجات ۴۰,۰۰۰ روپے</strong> بنتے ہیں، اور پچھلا ۲۰,۰۰۰ ملا کر <strong>کل رقم بالکل ۸۰,۰۰۰ روپے</strong> ہاتھ میں موجود آتی ہے! اس طرح ایک روپیہ کا بھی فرق نہیں آتا۔
            </p>
        </div>
    </div>

    <!-- Card 5: Dos and Don'ts -->
    <div class="clean-card mb-0">
        <h2 class="fw-bold text-danger border-bottom pb-2 mb-3" style="font-size: 2.2rem;">
            <i class="fas fa-shield-alt me-2"></i> ۵. ضروری ہدایات (Dos & Don'ts)
        </h2>
        <div class="row g-4">
            <div class="col-md-6">
                <div class="clean-box-green h-100">
                    <h3 class="fw-bold text-success mb-2" style="font-size: 1.8rem;"><i class="fas fa-check-circle me-2"></i> کیا کرنا لازمی ہے؟ (DOs)</h3>
                    <ul class="fs-4 lh-lg mb-0 text-dark">
                        <li>خالص آمدن اور اخراجات کا اندراج باقاعدگی سے کریں۔</li>
                        <li>تاریخ کا انتخاب درست مہینے کے مطابق کریں۔</li>
                        <li>ہر بڑے کام سے پہلے <strong>بیک اپ (Backup)</strong> ڈاؤن لوڈ کریں۔</li>
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="clean-box-gold h-100" style="background: #fff5f5; border-color: #feb2b2;">
                    <h3 class="fw-bold text-danger mb-2" style="font-size: 1.8rem;"><i class="fas fa-times-circle me-2"></i> کس چیز سے بچنا ضروری ہے؟ (DON'Ts)</h3>
                    <ul class="fs-4 lh-lg mb-0 text-dark">
                        <li>خلاصہ بناتے وقت پچھلے بقایا جات (Carry Over) کو پلس نہ کریں۔</li>
                        <li>پرانے کھاتوں کا ڈیٹا بلا وجہ ڈیلیٹ نہ کریں۔</li>
                        <li>ایک ہی چندہ یا انکم کا اندراج دو بار نہ کریں۔</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

</div>

<?php include 'footer.php'; ?>
