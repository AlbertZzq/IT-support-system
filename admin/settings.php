<?php
require_once __DIR__.'/../includes/functions.php';
require_role('Administrator'); $p=db(); $pageTitle='System Settings'; $pageClass='admin-controls'; $error='';
$priorities=select_options($p,'priorities','priority_id','priority_name');
$categories=select_options($p,'categories','category_id','category_name');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $name=is_string($_POST['display_name']??null)?trim($_POST['display_name']):'';
    $priority=filter_var($_POST['default_priority']??null,FILTER_VALIDATE_INT);
    $category=($_POST['default_category']??null)===''?null:filter_var($_POST['default_category']??null,FILTER_VALIDATE_INT);
    if ($name==='' || mb_strlen($name)>64 || preg_match('/[[:cntrl:]]/',$name) ||
        !in_array($priority,array_map('intval',array_column($priorities,'priority_id')),true) ||
        ($category!==null && !in_array($category,array_map('intval',array_column($categories,'category_id')),true))) {
        $error='Select valid ticket defaults and a display name of 1 to 64 characters.';
    } else {
        admin_transaction($p,function() use($p,$name,$priority,$category) {
            $old=$p->query('SELECT * FROM system_settings WHERE id=1 FOR UPDATE')->fetch();
            $changes=[];
            foreach (['display_name'=>$name,'default_priority'=>$priority,'default_category'=>$category] as $key=>$value) {
                if ((string)$old[$key] !== (string)$value) $changes[]=$key.': '.($old[$key]??'None').' -> '.($value??'None');
            }
            if ($changes) {
                auto_query($p,'UPDATE system_settings SET display_name=?,default_priority=?,default_category=? WHERE id=1',[$name,$priority,$category]);
                audit_event($p,current_user(),'Settings Changed','Settings','1',implode('; ',$changes));
            }
        });
        flash('success','Settings saved.'); redirect('/admin/settings.php');
    }
}
$s=site_settings($p); require __DIR__.'/../includes/header.php'; ?>
<div class="page-heading"><div><p class="eyebrow">Administration</p><h1>System Settings</h1><p class="muted">Defaults apply to new requests only. Existing tickets keep their values.</p></div></div>
<section class="panel"><h2>General settings</h2><?php if ($error): ?><p class="flash flash-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="filters" method="post"><?= csrf_field() ?><label>Application display name<input required maxlength="64" name="display_name" value="<?= e($s['display_name']) ?>"></label>
<label>Default priority<select name="default_priority"><?php foreach($priorities as $v): ?><option value="<?= (int)$v['priority_id'] ?>" <?= $v['priority_id']==$s['default_priority']?'selected':'' ?>><?= e($v['priority_name']) ?></option><?php endforeach; ?></select></label>
<label>Default category<select name="default_category"><option value="">Requester selects</option><?php foreach($categories as $v): ?><option value="<?= (int)$v['category_id'] ?>" <?= $v['category_id']==$s['default_category']?'selected':'' ?>><?= e($v['category_name']) ?></option><?php endforeach; ?></select></label><button>Save settings</button></form></section>
<section class="panel"><h2>SLA policy <small class="badge neutral">Read-only</small></h2><p>Default due dates: Critical +1 day, High +3, Medium +5, Low +7. The due date covers the entire calendar day. Active tickets enter At Risk within 24 hours and Urgent within 4; at the deadline they become Overdue.</p></section>
<section class="panel"><h2>Automation and notifications</h2><p>Assignment, public comment, status and deadline delivery switches are managed by the existing automation rules.</p><a href="automation.php">Manage automation rules</a></section>
<?php require __DIR__.'/../includes/footer.php';
