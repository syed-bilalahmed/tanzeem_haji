<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('notices_edit')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to edit notices.</div>");
}
include 'header.php';

if (!isset($_GET['id'])) {
    die("Invalid request");
}

$id = $_GET['id'];
$stmt = $pdo->prepare("SELECT * FROM notices WHERE id = ?");
$stmt->execute([$id]);
$notice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$notice) {
    die("Notice not found");
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $date = $_POST['date'];
    $topic = $_POST['topic'];
    $details = $_POST['details'];
    $lang = $_POST['lang'];

    // Signature logic
    $signature_setting = $_POST['signature_setting'] ?? 'sadr_only';
    $footer_text = $_POST['footer_text'] ?? '';
    $developer_credit = $_POST['developer_credit'] ?? 'Developed by: Syed Bilal Ahmed';

    $update_stmt = $pdo->prepare("UPDATE notices SET notice_date = ?, topic = ?, details = ?, lang = ?, signatures = ?, footer_text = ?, developer_credit = ? WHERE id = ?");
    if ($update_stmt->execute([$date, $topic, $details, $lang, $signature_setting, $footer_text, $developer_credit, $id])) {
        echo "<script>alert('Notice updated successfully!'); window.location.href='notices.php';</script>";
    } else {
        echo "<div class='alert alert-danger'>Error updating notice.</div>";
    }
}
function clean_notice_html_for_editor($details) {
    if (empty($details)) {
        return '';
    }
    
    // Normalize newlines
    $details = str_replace(["\r\n", "\r"], "\n", $details);
    
    // If it's plain text (no HTML tags at all)
    if ($details === strip_tags($details)) {
        $lines = explode("\n", $details);
        $paragraphs = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $paragraphs[] = '<p>' . htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8') . '</p>';
            }
        }
        return !empty($paragraphs) ? implode('', $paragraphs) : '<p>&nbsp;</p>';
    }
    
    // If <li> contains <br>, split into multiple <li> items
    $details = preg_replace_callback('/<li\b([^>]*)>(.*?)<\/li>/is', function($matches) {
        $attrs = $matches[1];
        $content = $matches[2];
        if (stripos($content, '<br') !== false) {
            $parts = preg_split('/<br\s*\/?>\s*/i', $content);
            $new_li = [];
            foreach ($parts as $part) {
                $trimmed = trim(strip_tags($part));
                if ($trimmed !== '' || stripos($part, '<img') !== false) {
                    $new_li[] = '<li' . $attrs . '>' . trim($part) . '</li>';
                }
            }
            return !empty($new_li) ? implode('', $new_li) : $matches[0];
        }
        return $matches[0];
    }, $details);

    // If <p> contains <br>, split into multiple <p> paragraphs
    $details = preg_replace_callback('/<p\b([^>]*)>(.*?)<\/p>/is', function($matches) {
        $attrs = $matches[1];
        $content = $matches[2];
        if (stripos($content, '<br') !== false) {
            $parts = preg_split('/<br\s*\/?>\s*/i', $content);
            $new_p = [];
            foreach ($parts as $part) {
                $trimmed = trim(strip_tags($part));
                if ($trimmed !== '' || stripos($part, '<img') !== false) {
                    $new_p[] = '<p' . $attrs . '>' . trim($part) . '</p>';
                }
            }
            return !empty($new_p) ? implode('', $new_p) : '<p' . $attrs . '>&nbsp;</p>';
        }
        return $matches[0];
    }, $details);
    
    // Loose <br> outside tags into </p><p>
    if (stripos($details, '<br') !== false) {
        $details = preg_replace('/<br\s*\/?>\s*/i', '</p><p>', $details);
    }
    
    // Ensure properly wrapped if starts with loose text
    if (!preg_match('/^\s*<(p|ul|ol|table|h[1-6]|blockquote|div|figure)/i', $details)) {
        $details = '<p>' . $details . '</p>';
    }
    
    return $details;
}
?>

<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center;">
        <h2 class="section-title">ترمیم نوٹیفکیشن (Edit Notice)</h2>
        <a href="notices.php" class="btn btn-secondary">واپس (Back)</a>
    </div>
    
    <form method="post">
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>زبان (Language):</label>
                    <select name="lang" class="form-control" onchange="changeLang(this.value)">
                        <option value="ur" <?php echo ($notice['lang']??'ur')=='ur'?'selected':''; ?>>Urdu (اردو)</option>
                        <option value="en" <?php echo ($notice['lang']??'ur')=='en'?'selected':''; ?>>English</option>
                    </select>
                </div>
            </div>
             <div class="col-md-6">
                 <?php 
                 $has_sig = !empty($notice['signatures']) && $notice['signatures'] !== 'no_signature'; 
                 $sig_val = $notice['signatures'] ?? 'all_cabinet';
                 $cabinet_members = $pdo->query("SELECT * FROM signature_members WHERE member_type = 'cabinet' AND status = 'active' ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
                 if (empty($cabinet_members)) {
                     $cabinet_members = [
                         ['role_ur' => 'صدر تنظیم', 'name_ur' => 'کرنل کامل شاہ (ر)'],
                         ['role_ur' => 'نائب صدر', 'name_ur' => 'سید فواد حسین شاہ'],
                         ['role_ur' => 'جنرل سیکریٹری', 'name_ur' => 'سید حارث شاہ'],
                         ['role_ur' => 'جوائنٹ سیکرٹری', 'name_ur' => 'سید خرم شاہ'],
                         ['role_ur' => 'فنانس سیکرٹری', 'name_ur' => 'سید عافیت حسین شاہ'],
                         ['role_ur' => 'انفارمیشن سیکرٹری', 'name_ur' => 'سید بلال احمد']
                     ];
                 }
                 ?>
                 <div class="form-group">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="mb-0 fw-bold">دستخط کی ترتیبات (Signature Settings):</label>
                        <div class="form-check form-switch m-0" dir="ltr">
                            <input class="form-check-input" type="checkbox" id="enable_signatures_toggle" <?php echo $has_sig ? 'checked' : ''; ?> onchange="toggleSignatureBox(this.checked)">
                            <label class="form-check-label small fw-bold" for="enable_signatures_toggle">دستخط شامل کریں (Enable)</label>
                        </div>
                    </div>
                    <div id="signature_options_wrapper" style="<?php echo $has_sig ? 'display:block;' : 'display:none;'; ?>">
                        <select name="signature_setting" id="signature_setting_select" class="form-control">
                            <option value="cabinet_table" <?php echo ($sig_val == 'cabinet_table') ? 'selected' : ''; ?>>★ تمام کابینہ دستخط بذریعہ ٹیبل (Cabinet Signatures Table)</option>
                            <option value="all_cabinet_members_table" <?php echo ($sig_val == 'all_cabinet_members_table') ? 'selected' : ''; ?>>★ تمام کابینہ و قوم ممبران بذریعہ ٹیبل (All Cabinet & Qaum in Table)</option>
                            <option value="all_cabinet" <?php echo in_array($sig_val, ['all_cabinet', 'all']) ? 'selected' : ''; ?>>★ تمام کابینہ اور صدر تنظیم (کابینہ ممبران اوپر، صدر نیچے)</option>
                            <option value="all_cabinet_members" <?php echo ($sig_val == 'all_cabinet_members') ? 'selected' : ''; ?>>★ تمام کابینہ، صدر اور قوم کے ممبران (All Cabinet, President & Qaum Members)</option>
                            <option value="sadr_only" <?php echo ($sig_val == 'sadr_only') ? 'selected' : ''; ?>>صرف صدر (President Only)</option>
                            <option value="sadr_naibsadr" <?php echo ($sig_val == 'sadr_naibsadr') ? 'selected' : ''; ?>>صدر اور نائب صدر (President & Vice President)</option>
                            <option value="sadr_gensec" <?php echo ($sig_val == 'sadr_gensec') ? 'selected' : ''; ?>>صدر اور جنرل سیکرٹری (President & General Sec)</option>
                            <option value="sadr_joint" <?php echo ($sig_val == 'sadr_joint') ? 'selected' : ''; ?>>صدر اور جوائنٹ سیکرٹری (President & Joint Sec)</option>
                            <option value="sadr_finance" <?php echo ($sig_val == 'sadr_finance') ? 'selected' : ''; ?>>صدر اور فنانس سیکرٹری (President & Finance Sec)</option>
                            <option value="sadr_info" <?php echo ($sig_val == 'sadr_info') ? 'selected' : ''; ?>>صدر اور انفارمیشن سیکرٹری (President & Info Sec)</option>
                            <option value="sadr_members" <?php echo in_array($sig_val, ['sadr_members', 'sadr_gensec_members', 'sadr_finance_members', 'sadr_naibsadr_members', 'sadr_joint_members', 'sadr_info_members']) ? 'selected' : ''; ?>>صدر اور قوم کے ممبران (President & Qaum Member Table)</option>
                            <option value="members_only" <?php echo ($sig_val == 'members_only') ? 'selected' : ''; ?>>صرف قوم کے ممبران (Qaum Members Only)</option>
                            <option value="no_signature" <?php echo ($sig_val == 'no_signature') ? 'selected' : ''; ?>>کوئی دستخط نہیں (No Signature)</option>
                        </select>
                        <div class="mt-2 text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary py-1 px-2" onclick="insertSignatureTable()">
                                <i class="fas fa-table text-primary"></i> متن میں دستخط ٹیبل داخل کریں (Insert Table in Details)
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>تاریخ (Date):</label>
            <input type="date" name="date" required value="<?php echo $notice['notice_date']; ?>">
        </div>

        <div class="form-group">
            <label class="fw-bold">عنوان (Topic/Subject):</label>
            <input type="text" name="topic" required value="<?php echo htmlspecialchars($notice['topic']); ?>">
        </div>

        <!-- Quick Template Bar for the Text Editor -->
        <div class="p-2 mb-2 bg-light border rounded d-flex align-items-center justify-content-between flex-wrap" style="gap: 6px;">
            <div class="fw-bold text-dark small">
                <i class="fas fa-magic text-primary"></i> فوری نمونہ جات (Quick Templates):
            </div>
            <div class="d-flex flex-wrap gap-1" style="gap: 5px;">
                <button type="button" class="btn btn-outline-primary btn-sm py-1 px-2" onclick="loadNoticeTemplate('meeting')">
                    <i class="fas fa-calendar-check"></i> اجلاس کا نوٹس
                </button>
                <button type="button" class="btn btn-outline-success btn-sm py-1 px-2" onclick="loadNoticeTemplate('announcement')">
                    <i class="fas fa-bullhorn"></i> عام اطلاع / اعلان
                </button>
                <button type="button" class="btn btn-outline-info btn-sm py-1 px-2" onclick="loadNoticeTemplate('table')">
                    <i class="fas fa-table"></i> جدول / ٹیبل فارمیٹ
                </button>
                <button type="button" class="btn btn-outline-dark btn-sm py-1 px-2" onclick="insertSignatureTable()">
                    <i class="fas fa-signature text-warning"></i> دستخط ٹیبل
                </button>
            </div>
        </div>

        <div class="form-group mb-3">
            <label class="fw-bold">تفصیل (Details):</label>
            <textarea name="details" id="editor" rows="10"><?php echo htmlspecialchars(clean_notice_html_for_editor($notice['details'])); ?></textarea>
        </div>

        <!-- Footer Text and Notes Section -->
        <div class="card p-3 my-3" style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 8px;">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap" style="gap: 8px;">
                <label class="fw-bold mb-0 text-dark" style="font-size: 15px;">
                    <i class="fas fa-sticky-note text-warning"></i> فوٹر نوٹ اور خصوصی ہدایات (Footer Note & Special Instructions):
                </label>
                <span class="badge bg-secondary">اختیاری (Optional)</span>
            </div>
            
            <p class="small text-muted mb-2">
                اگر آپ نوٹس کے نیچے خصوصی ہدایات، وقت کی پابندی یا نقل برائے کی تفصیل شامل کرنا چاہتے ہیں تو نیچے دیے گئے نمونہ بٹنوں پر کلک کریں یا خود تحریر کریں۔
            </p>

            <!-- Quick Preset Chips -->
            <div class="mb-2 d-flex flex-wrap" style="gap: 6px;">
                <button type="button" class="btn btn-outline-dark btn-sm py-1 px-2" onclick="appendFooterNote('نوٹ: برائے مہربانی تمام معزز اراکین مقررہ وقت کی پابندی فرمائیں۔')">
                    + وقت کی پابندی
                </button>
                <button type="button" class="btn btn-outline-dark btn-sm py-1 px-2" onclick="appendFooterNote('نقل برائے معلومات و ضروری کارروائی:\n۱۔ جملہ اراکین کابینہ\n۲۔ دفتر ریکارڈ / نوٹس بورڈ')">
                    + نقل برائے کابینہ
                </button>
                <button type="button" class="btn btn-outline-dark btn-sm py-1 px-2" onclick="appendFooterNote('نوٹ: ناگزیر وجوہات کی بنا پر غیر حاضر رہنے والے اراکین پیشگی اطلاع جنرل سیکرٹری کو دیں۔')">
                    + پیشگی اطلاع
                </button>
                <button type="button" class="btn btn-outline-dark btn-sm py-1 px-2" onclick="appendFooterNote('نوٹ: یہ نوٹیفکیشن تمام متعلقہ اراکین کو بذریعہ واٹس ایپ بھی ارسال کر دیا گیا ہے۔')">
                    + بذریعہ واٹس ایپ
                </button>
                <button type="button" class="btn btn-outline-dark btn-sm py-1 px-2" onclick="appendFooterNote('یہ نوٹیفکیشن باضابطہ دستخط و مہر کے بعد فوری طور پر نافذ العمل ہوگا۔')">
                    + فوری نفاذ
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm py-1 px-2" onclick="clearFooterNote()">
                    <i class="fas fa-times"></i> صاف کریں
                </button>
            </div>

            <textarea name="footer_text" id="footer_text" class="form-control" rows="3" placeholder="یہاں فوٹر نوٹ یا ہدایات لکھیں... یا اوپر والے بٹنوں پر کلک کر کے شامل کریں۔" style="font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', serif; font-size: 16px; direction: rtl; text-align: right;"><?php echo htmlspecialchars($notice['footer_text'] ?? ''); ?></textarea>

            <!-- Bottom Print Footer Settings (Editable Developer / Printed By Credit) -->
            <div class="mt-3 p-3 bg-white rounded border">
                <div class="row align-items-center">
                    <div class="col-md-7">
                        <label class="fw-bold small text-dark mb-1">
                            <i class="fas fa-signature text-primary"></i> پرنٹ فوٹر کریڈٹ (Printed / Developed By):
                        </label>
                        <input type="text" name="developer_credit" id="developer_credit" class="form-control form-control-sm" value="<?php echo htmlspecialchars($notice['developer_credit'] ?? 'Developed by: Syed Bilal Ahmed'); ?>" placeholder="Developed by: Syed Bilal Ahmed">
                        <small class="text-muted">آپ اپنی مرضی کا کوئی بھی نام یا تحریر لکھ سکتے ہیں (مثلاً: Printed by: Syed Bilal یا کوئی ادارہ/عہدہ)۔</small>
                    </div>
                    <div class="col-md-5 text-md-end mt-2 mt-md-0">
                        <label class="fw-bold small text-dark mb-1">
                            <i class="fas fa-file-alt text-secondary"></i> پیج نمبرنگ (Page Number):
                        </label>
                        <div class="text-muted fw-bold small p-1 bg-light border rounded text-center">
                            Page 1 of 1 (خودکار)
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary btn-lg px-4"><i class="fas fa-save"></i> تازہ ترین کریں (Update Notice)</button>
    </form>
</div>

<style>
    .ck-editor__editable_inline {
        min-height: 420px;
        font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        font-size: 18px;
        line-height: 2;
    }
    .ck-content[dir="rtl"] ul, .ck-content[dir="rtl"] ol {
        padding-right: 35px;
        padding-left: 0;
        margin-right: 15px;
    }
    .ck-content[dir="rtl"] li {
        text-align: right;
        list-style-position: outside;
        margin-bottom: 6px;
    }
    .ck-content[dir="ltr"] ul, .ck-content[dir="ltr"] ol {
        padding-left: 35px;
        padding-right: 0;
        margin-left: 15px;
    }
    .ck-content p {
        margin-bottom: 12px;
    }
</style>
<!-- CKEditor 5 Superbuild CDN -->
<script src="https://cdn.ckeditor.com/ckeditor5/40.1.0/super-build/ckeditor.js"></script>
<script>
    CKEDITOR.ClassicEditor.create(document.querySelector('#editor'), {
        language: 'en',
        toolbar: {
            items: [
                'heading', '|',
                'undo', 'redo', '|', 'fontSize', 'fontFamily', 'fontColor', 'fontBackgroundColor', '|',
                'bold', 'italic', 'underline', 'strikethrough', 'subscript', 'superscript', 'removeFormat', '|',
                'alignment', '|',
                'numberedList', 'bulletedList', 'outdent', 'indent', '|',
                'link', 'insertTable', 'blockQuote', 'horizontalLine'
            ],
            shouldNotGroupWhenFull: true
        },
        heading: {
            options: [
                { model: 'paragraph', title: 'Paragraph (عام متن)', class: 'ck-heading_paragraph' },
                { model: 'heading1', view: 'h1', title: 'Heading 1 (بڑی سرخی)', class: 'ck-heading_heading1' },
                { model: 'heading2', view: 'h2', title: 'Heading 2 (درمیانی سرخی)', class: 'ck-heading_heading2' },
                { model: 'heading3', view: 'h3', title: 'Heading 3 (چھوٹی سرخی)', class: 'ck-heading_heading3' }
            ]
        },
        htmlSupport: {
            allow: [ { name: /.*/, attributes: true, classes: true, styles: true } ]
        },
        table: {
            contentToolbar: [
                'tableColumn', 'tableRow', 'mergeTableCells',
                'tableProperties', 'tableCellProperties'
            ]
        },
        // Explicitly remove all Premium/Commercial features to avoid license locks/errors
        removePlugins: [
            // Commercial Features (Require License)
            'ExportPdf', 'ExportWord', 'ImportWord', 'CKBox', 'CKFinder', 'EasyImage', 
            'RealTimeCollaborativeComments', 'RealTimeCollaborativeTrackChanges', 
            'RealTimeCollaborativeRevisionHistory', 'PresenceList', 'Comments', 
            'TrackChanges', 'TrackChangesData', 'RevisionHistory', 'Pagination', 
            'WProofreader', 'MathType', 'SlashCommand', 'Template', 'DocumentOutline', 
            'FormatPainter', 'TableOfContents', 'PasteFromOfficeEnhanced', 
            'CaseChange', 'AIAssistant', 'MergeFields', 'MultiLevelList'
        ],
        fontFamily: {
            options: [
                'default',
                'Jameel Noori Nastaleeq',
                'Noto Nastaliq Urdu',
                'Arial, Helvetica, sans-serif',
                'Courier New, Courier, monospace',
                'Georgia, serif',
                'Lucida Sans Unicode, Lucida Grande, sans-serif',
                'Tahoma, Geneva, sans-serif',
                'Times New Roman, Times, serif',
                'Trebuchet MS, Helvetica, sans-serif',
                'Verdana, Geneva, sans-serif'
            ],
            supportAllValues: true
        },
        fontSize: {
            options: [
                9, 10, 11, 12, 13, 14, 15, 'default', 17, 18, 19, 20, 22, 24, 26, 28, 30
            ]
        }
    })
    .then(editor => {
        window.editor = editor; 
        
        // Map Shift+Enter to regular Enter so users never accidentally create soft breaks (<br>)
        editor.keystrokes.set('shift+enter', (data, cancel) => {
            editor.execute('enter');
            cancel();
        });

        // Helper to ensure lists apply cleanly to individual lines/selections without turning whole paragraphs into a bullet
        function prepareListExecution() {
            try {
                const model = editor.model;
                const doc = model.document;
                const selection = doc.selection;
                const selectedBlocks = Array.from(selection.getSelectedBlocks());
                if (selectedBlocks.length === 0) return;

                model.change(writer => {
                    for (const block of selectedBlocks) {
                        if (block.name !== 'paragraph') continue;

                        // 1. Split any softBreak (<br>) elements inside the block
                        const softBreaks = [];
                        for (const child of block.getChildren()) {
                            if (child.is('element', 'softBreak')) {
                                softBreaks.push(child);
                            }
                        }

                        if (softBreaks.length > 0) {
                            for (let i = softBreaks.length - 1; i >= 0; i--) {
                                const sb = softBreaks[i];
                                const pos = writer.createPositionBefore(sb);
                                writer.remove(sb);
                                writer.split(pos);
                            }
                        } else if (!selection.isCollapsed) {
                            // 2. If user selected a single line/sentence inside a larger paragraph
                            const blockRange = writer.createRangeIn(block);
                            const firstPos = selection.getFirstPosition();
                            const lastPos = selection.getLastPosition();

                            const isEntireBlock = firstPos.isTouching(blockRange.start) && lastPos.isTouching(blockRange.end);

                            if (!isEntireBlock && firstPos.parent === block && lastPos.parent === block) {
                                if (!lastPos.isTouching(blockRange.end)) {
                                    writer.split(lastPos);
                                }
                                if (!firstPos.isTouching(blockRange.start)) {
                                    writer.split(firstPos);
                                }
                            }
                        }
                    }
                });
            } catch (err) {
                console.warn("prepareListExecution notice:", err);
            }
        }

        // Attach to bulletedList & numberedList commands with high priority
        const bulletCommand = editor.commands.get('bulletedList');
        if (bulletCommand) {
            bulletCommand.on('execute', () => {
                prepareListExecution();
            }, { priority: 'high' });
        }

        const numberCommand = editor.commands.get('numberedList');
        if (numberCommand) {
            numberCommand.on('execute', () => {
                prepareListExecution();
            }, { priority: 'high' });
        }

        window.changeLang = function(lang) {
            const dir = (lang === 'en') ? 'ltr' : 'rtl';
            const align = (lang === 'en') ? 'left' : 'right';
            editor.editing.view.change(writer => {
                writer.setAttribute('dir', dir, editor.editing.view.document.getRoot());
                writer.setStyle('text-align', align, editor.editing.view.document.getRoot());
            });
        };

        const initialLang = document.querySelector('select[name="lang"]').value;
        window.changeLang(initialLang);
    })
    .catch(error => {
        console.error("CKEditor Init Error:", error);
    });

function toggleSignatureBox(isEnabled) {
    const wrapper = document.getElementById('signature_options_wrapper');
    const select = document.getElementById('signature_setting_select');
    if (isEnabled) {
        wrapper.style.display = 'block';
        if (select.value === 'no_signature') {
            select.value = 'all_cabinet';
        }
    } else {
        wrapper.style.display = 'none';
        select.value = 'no_signature';
    }
}

// Quick Footer Note Presets
function appendFooterNote(text) {
    const ft = document.getElementById('footer_text');
    if (ft.value.trim() !== '') {
        ft.value += "\n" + text;
    } else {
        ft.value = text;
    }
    ft.focus();
}

function clearFooterNote() {
    document.getElementById('footer_text').value = '';
}

// Quick Notice Templates for Editor
function loadNoticeTemplate(type) {
    if (!window.editor) return;
    const currentData = window.editor.getData().trim();
    if (currentData !== '' && currentData !== '<p>&nbsp;</p>' && !confirm('کیا آپ موجودہ متن تبدیل کر کے منتخب کردہ نمونہ لوڈ کرنا چاہتے ہیں؟')) {
        return;
    }
    
    const topicInput = document.querySelector('input[name="topic"]');
    let content = '';

    if (type === 'meeting') {
        content = `<p>تمام معزز اراکین و عہدیداران کو مطلع کیا جاتا ہے کہ تنظیم کا ایک اہم اجلاس منعقد ہو رہا ہے۔ تمام احباب سے شرکت کی پرخلوص درخواست ہے۔</p>
<p><strong>تاریخ و وقت:</strong> بروز اتوار بوقت شام 5:00 بجے</p>
<p><strong>مقام:</strong> دفتر تنظیم حضرت حاجی بہادرؒ، کوہاٹ</p>
<p><strong>اجلاس کے اہم نکات (Agenda):</strong></p>
<ul>
    <li>تلاوت کلام پاک اور ہدیہ نعت رسول مقبول ﷺ</li>
    <li>گزشتہ اجلاس کی کارروائی کی توثیق</li>
    <li>ماہانہ مالیاتی رپورٹ برائے آمدن و اخراجات کا جائزہ</li>
    <li>مستقبل کے فلاحی و انتظامی امور پر مشاورت</li>
    <li>دعائیہ کلمات اور اختتام</li>
</ul>`;
        if (topicInput && !topicInput.value) topicInput.value = 'اطلاع برائے ماہانہ اجلاس عام';
    } else if (type === 'announcement') {
        content = `<p>بخدمت جملہ ممبران و متعلقین باادب گزارش ہے کہ تنظیم کے ضروری فیصلے کے مطابق درج ذیل امور سے آگاہ کیا جاتا ہے:</p>
<ul>
    <li>تمام ممبران ماہانہ فنڈ و چندہ کی ادائیگی بروقت یقینی بنائیں۔</li>
    <li>کسی بھی تجویز یا مسئلہ کی صورت میں جنرل سیکرٹری یا صدر تنظیم سے رابطہ فرمائیں۔</li>
    <li>تنظیم کی فلاحی سرگرمیوں میں بڑھ چڑھ کر حصہ لیں۔</li>
</ul>
<p>آپ کے تعاون اور خلوص کے لیے بے حد شکر گزار ہیں۔</p>`;
        if (topicInput && !topicInput.value) topicInput.value = 'ضروری اطلاع برائے تمام اراکین';
    } else if (type === 'table') {
        content = `<p>تنظیم حضرت حاجی بہادرؒ کے متعلقہ ریکارڈ کا تفصیلی گوشوارہ درج ذیل ہے:</p>
<figure class="table">
<table style="border-collapse: collapse; width: 100%;">
    <thead>
        <tr>
            <th style="border: 1px solid #000; padding: 8px;">شمار #</th>
            <th style="border: 1px solid #000; padding: 8px;">تفصیل / مد</th>
            <th style="border: 1px solid #000; padding: 8px;">رقم (روپے)</th>
            <th style="border: 1px solid #000; padding: 8px;">کیفیت</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">1</td>
            <td style="border: 1px solid #000; padding: 6px;">آمدن چندہ مہم</td>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">50,000</td>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">وصول شدہ</td>
        </tr>
        <tr>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">2</td>
            <td style="border: 1px solid #000; padding: 6px;">مرمت و دیکھ بھال</td>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">15,000</td>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">ادا شدہ</td>
        </tr>
    </tbody>
</table>
</figure>
<p>تمام متعلقہ حسابات کی جانچ پڑتال مکمل کر لی گئی ہے۔</p>`;
        if (topicInput && !topicInput.value) topicInput.value = 'مالیاتی گوشوارہ و تفصیلی رپورٹ';
    }
    
    window.editor.setData(content);
}

// Insert Signature Table directly into Editor
function insertSignatureTable() {
    if (!window.editor) return;
    const cabinetData = <?php echo json_encode($cabinet_members); ?>;
    
    let rowsHtml = '';
    let count = 1;
    if (cabinetData && cabinetData.length > 0) {
        cabinetData.forEach(m => {
            const role = m.role_ur || m.role_en || '';
            const name = m.name_ur || m.name_en || '';
            rowsHtml += `
        <tr style="height: 48px;">
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">${count++}</td>
            <td style="border: 1px solid #000; padding: 6px; text-align: center; font-weight: bold;">${role}</td>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">${name}</td>
            <td style="border: 1px solid #000; padding: 6px; text-align: center;">&nbsp;</td>
        </tr>`;
        });
    }

    const tableHtml = `
<p><strong>دستخط مع معزز اراکین و عہدیداران (Cabinet Signatures):</strong></p>
<figure class="table">
<table style="width: 100%; border-collapse: collapse; text-align: center; margin-top: 15px;">
    <thead>
        <tr style="background-color: #f2f2f2;">
            <th style="border: 1px solid #000; padding: 8px; width: 8%; text-align: center;">#</th>
            <th style="border: 1px solid #000; padding: 8px; width: 32%; text-align: center;">عہدہ (Designation)</th>
            <th style="border: 1px solid #000; padding: 8px; width: 35%; text-align: center;">نام (Name)</th>
            <th style="border: 1px solid #000; padding: 8px; width: 25%; text-align: center;">دستخط (Signature)</th>
        </tr>
    </thead>
    <tbody>
        ${rowsHtml}
    </tbody>
</table>
</figure>
<p>&nbsp;</p>`;

    const currentData = window.editor.getData().trim();
    if (currentData === '' || currentData === '<p>&nbsp;</p>') {
        window.editor.setData(tableHtml);
    } else {
        window.editor.setData(currentData + '<br>' + tableHtml);
    }
}
</script>

<?php include 'footer.php'; ?>
