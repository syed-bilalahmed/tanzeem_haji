<?php
/**
 * Auto-Setup: Inserts default settings for a fresh install.
 * Called from config.php after setup_tables.php
 */

$default_settings = [
    'org_name'           => 'تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ',
    'org_name_en'        => 'Tanzeem e Aulad Hazrat Haji Bahadur, Kohat',
    'hero_title'         => 'خوش آمدید - تنظیم اولاد حضرت حاجی بہادرؒ',
    'hero_title_en'      => 'Welcome to Tanzeem e Aulad Hazrat Haji Bahadur Since 1657',
    'hero_subtitle'      => 'روحانیت اور خدمت خلق کے ذریعے انسانیت کی خدمت',
    'hero_subtitle_en'   => 'Serving Humanity with Spirituality & Dedication',
    'about_text'         => '',
    'about_text_en'      => '',
    'contact_address'    => 'کوہاٹ، خیبر پختونخوا، پاکستان',
    'contact_address_en' => 'Kohat, Khyber Pakhtunkhwa, Pakistan',
    'contact_phone'      => '',
    'contact_email'      => ''
];

$sql = "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = setting_value";
$stmt = $pdo->prepare($sql);

foreach ($default_settings as $key => $value) {
    $stmt->execute([$key, $value]);
}
?>
