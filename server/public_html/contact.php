<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/web.php';
$version=$config['policy_version']??'';
if (($config['intake']??false)!==true || !preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D',$version)) reject(503);
$policy=__DIR__.'/privacy.html';
if (!is_file($policy) || !hash_equals($config['policy_sha256']??'',hash_file('sha256',$policy))) reject(503);
if (isset($_GET['receipt']) && isset($_SESSION['receipt']) && $method==='GET')
    page('お問い合わせを受け付けました','<p>受付番号 <strong>'.h($_SESSION['receipt']).'</strong></p><p>受付は契約の成立を意味しません。</p><a href="/contact.php">別のお問い合わせ</a>');
$choices=[
    'inquiry_type'=>['お問い合わせ区分',['estimate'=>'見積もり','consult'=>'相談','other'=>'その他']],
    'client_type'=>['お客様区分',['person'=>'個人','corporate'=>'法人','group'=>'団体']],
    'service'=>['サービス',['web'=>'Webサイト制作・運用','app'=>'Webアプリ・システム開発','support'=>'事務代行・業務サポート','other'=>'その他']],
];
$fields=['person_name'=>['お名前（必須）',50],'organization_name'=>['会社・団体名（法人・団体は必須）',120],
    'email'=>['返信先メールアドレス（必須）',254],'phone'=>['電話番号',20],'budget'=>['予算',60],'desired_deadline'=>['納期',60]];
$error='';
if ($method==='GET') $_SESSION['request']=randomToken();
else {
    if (!isset($_SESSION['request']) || !hash_equals($_SESSION['request'],post('request')) || post('policy')!==$version) reject(409);
    if (!(new InquiryRateLimiter($db))->allow($_SERVER['REMOTE_ADDR'],keyBytes('hmac_key'))) reject(429);
    try {
        $payload=InquiryValidator::normalize(array_intersect_key($_POST,$choices+$fields+['message'=>1]));
        if (post('consent')!=='yes') throw new InvalidArgumentException();
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        $error='<p role="alert">必須項目、文字数、メールアドレス、法人・団体名と同意をご確認ください。</p>';
    }
    if (!$error) {
        $key=hash_hmac('sha256',post('request'),keyBytes('hmac_key'));
        try {$_SESSION['receipt']=(new InquiryRepository($db,$version))->register($payload,$key,true);}
        catch (InvalidArgumentException $e) {reject(409);}
        redirect('/contact.php?receipt');
    }
}
$html=$error.form('submit').'<input type="hidden" name="request" value="'.h($_SESSION['request']).'"><input type="hidden" name="policy" value="'.h($version).'">';
foreach ($choices as $key=>[$label,$items]) {
    $html.='<label>'.$label.'（必須）<select name="'.$key.'" required><option value="">選択してください</option>';
    foreach ($items as $value=>$name) $html.='<option value="'.$value.'"'.(post($key)===$value?' selected':'').'>'.$name.'</option>';
    $html.='</select></label>';
}
foreach ($fields as $key=>[$name,$max]) {
    $html.='<label>'.$name.'<input name="'.$key.'" type="'.($key==='email'?'email':'text').'" maxlength="'.$max.'" value="'.h(post($key)).'"'.(in_array($key,['email','person_name'],true)?' required':'').'></label>';
}
page('お問い合わせ',$html.'<label>ご相談内容（必須）<textarea rows="7" name="message" maxlength="2000" required>'.h(post('message')).'</textarea></label>
<a href="/privacy.html" target="_blank" rel="noopener">プライバシーポリシー（別画面）</a><label><input type="checkbox" name="consent" value="yes" required> 個人情報の取扱いに同意します</label><button>お問い合わせを送信する</button></form>');
