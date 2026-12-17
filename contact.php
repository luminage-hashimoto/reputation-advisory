<?php
// 送信先メールアドレス
$to = 'hashimoto@luminage.co.jp';

// POSTチェック
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.html');
    exit;
}

// 入力値取得
// プレーンテキストのメールなのでHTMLエスケープはしない（&などがそのまま届くように）。
// 改行以外の制御文字は除去する。
function clean_value($v) {
    $v = is_string($v) ? trim($v) : '';
    return preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
}
function clean_input($key) {
    return clean_value($_POST[$key] ?? null);
}

// フォーム種別・設置場所（許可した値以外は使わない）
// フォームは1つ（無料診断・資料請求）。資料PDFは自動送付せず、担当者がメールで送る
$variant = clean_input('form_variant');
if ($variant !== 'advisory') {
    header('Location: index.html?status=error');
    exit;
}
$location = clean_input('form_location');
if (!in_array($location, ['fv', 'mid', 'pricing', 'final'], true)) {
    $location = 'final';
}

// スパム対策：人間には見えない入力欄に値が入っていたら、送信せず完了扱いにする
if (clean_input('website') !== '') {
    header('Location: thanks.html');
    exit;
}

$wants   = ['無料診断', '資料請求'];
$sizes   = ['〜49名', '50〜299名', '300〜999名', '1,000名以上'];
$scopes  = ['検索のサジェスト・関連ワード', '検索結果の記事・掲示板', '生成AIの回答', 'Googleクチコミ', '転職口コミ', 'SNS', 'まだ分からない'];
$timings = ['すぐに', '3か月以内', '半年以内', '情報収集中'];

$company = clean_input('company');
$dept    = clean_input('dept');
$name    = clean_input('name');
$email   = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
$tel     = clean_input('tel');
$size    = clean_input('size');
$size    = in_array($size, $sizes, true) ? $size : '';

$want_list = [];
if (is_array($_POST['want'] ?? null)) {
    foreach ($_POST['want'] as $w) {
        $w = clean_value($w);
        if (in_array($w, $wants, true) && !in_array($w, $want_list, true)) {
            $want_list[] = $w;
        }
    }
}
$want = implode('・', $want_list);

$scope_list = [];
if (is_array($_POST['scope'] ?? null)) {
    foreach ($_POST['scope'] as $s) {
        $s = clean_value($s);
        if (in_array($s, $scopes, true)) {
            $scope_list[] = $s;
        }
    }
}
$scope   = implode('、', $scope_list);
$timing  = clean_input('timing');
$timing  = in_array($timing, $timings, true) ? $timing : '';
$message = clean_input('message');

// 必須チェック（会社名・氏名・メールアドレス・ご希望の内容が必須）
$ok = $company && $name && $email && $want_list;
if (!$ok) {
    header('Location: index.html?status=error#ra-contact');
    exit;
}

$location_labels = ['fv' => 'ファーストビュー', 'mid' => 'ページ中盤', 'pricing' => '料金プラン', 'final' => '最終フォーム'];
$variant_label = $want;

// 入力内容（管理者宛・自動返信で共通）
$detail = <<<EOT
ご希望の内容：{$want}
会社名　　　：{$company}
部署・役職　：{$dept}
お名前　　　：{$name}
メール　　　：{$email}
電話番号　　：{$tel}
従業員規模　：{$size}

気になっている範囲：{$scope}
検討時期　　：{$timing}

詳細・ご要望：
{$message}
EOT;

// メール本文（管理者宛）
$body = <<<EOT
【検索・AIレピュテーション顧問LP {$variant_label}】

{$detail}

─────────────────────────
フォーム設置場所：{$location_labels[$location]}（{$location}）
EOT;

$subject = "【ルミネージ】レピュテーション顧問：{$variant_label}のお申し込みが届きました";
$headers = implode("\r\n", [
    'From: noreply@luminage.co.jp',
    'Reply-To: ' . $email,
    'Content-Type: text/plain; charset=UTF-8',
    'X-Mailer: PHP/' . phpversion(),
]);

$sent = mb_send_mail($to, $subject, $body, $headers);

// 自動返信（申込者宛）
$auto_subject = "【ルミネージ】{$want}のお申し込みを受け付けました";
$auto_lead = "この度は「検索・AIレピュテーション顧問」の{$want}をお申し込みいただき、ありがとうございます。\n以下の内容で受け付けました。";
$auto_next = "担当者より半日以内にご連絡いたします（土日祝日含む）。\n資料をご請求いただいた場合は、担当者よりメールにてお送りします。\nお急ぎの場合は、お電話にてお問い合わせください。";

$auto_body = <<<EOT
{$company}
{$name} 様

{$auto_lead}

─────────────────────────
{$detail}
─────────────────────────

{$auto_next}

　TEL：03-5534-8907

──────────────────────────
株式会社ルミネージ
https://luminage.co.jp/
EOT;

$auto_headers = implode("\r\n", [
    'From: hashimoto@luminage.co.jp',
    'Content-Type: text/plain; charset=UTF-8',
    'X-Mailer: PHP/' . phpversion(),
]);

mb_send_mail($email, $auto_subject, $auto_body, $auto_headers);

if ($sent) {
    header('Location: thanks.html?v=' . $variant . '&loc=' . $location);
} else {
    header('Location: index.html?status=error#ra-contact');
}
exit;
