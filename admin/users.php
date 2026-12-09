<?php
require_once __DIR__.'/../includes/functions.php';
require_role('Administrator'); $p=db(); $pageTitle='User Management'; $pageClass='admin-controls'; $error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        admin_transaction($p,fn()=>save_account($p,current_user(),$_POST));
        flash('success','Account saved.'); redirect('/admin/users.php');
    } catch (InvalidArgumentException|DomainException|PDOException $ex) {
        $error=$ex instanceof PDOException?'Could not save account. Check for an existing email address.':$ex->getMessage();
        audit_event($p,current_user(),'Account Change Rejected','User',isset($_POST['id'])?(string)(int)$_POST['id']:null,'Account operation not applied.','Failure');
    }
}
$edit=null;
if (isset($_GET['edit'])) {
    $edit=auto_query($p,'SELECT user_id,full_name,email,role_name,active FROM users JOIN roles USING(role_id) WHERE user_id=?',[(int)$_GET['edit']])->fetch();
    if (!$edit) { http_response_code(404); exit('Account not found.'); }
}
$q=$_GET['q']??''; $roleFilter=$_GET['role']??'';
if (!is_string($q)||mb_strlen($q)>120||!is_string($roleFilter)||($roleFilter!==''&&!isset(ROLE_SESSION_NAMES[$roleFilter]))) { http_response_code(400); exit('Invalid account filters.'); }
$sql=' FROM users JOIN roles USING(role_id) WHERE (full_name LIKE ? OR email LIKE ?)'; $args=['%'.$q.'%','%'.$q.'%'];
if ($roleFilter!=='') { $sql.=' AND role_name=?'; $args[]=$roleFilter; }
$pages=max(1,(int)ceil(auto_query($p,'SELECT COUNT(*)'.$sql,$args)->fetchColumn()/25));
$page=max(1,min($pages,(int)($_GET['page']??1)));
$rows=auto_query($p,'SELECT user_id,full_name,email,role_name,active,created_at,last_login_at'.$sql.' ORDER BY full_name,user_id LIMIT 25 OFFSET '.(25*($page-1)),$args)->fetchAll();
require __DIR__.'/../includes/header.php'; ?>
<div class="page-heading"><div><p class="eyebrow">Administration</p><h1>User Management</h1><p class="muted">Manage access without deleting ticket ownership or history.</p></div><a class="button" href="?create=1#account">Create account</a></div>
<?php if ($error): ?><p class="flash flash-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($edit||isset($_GET['create'])): ?><section class="panel" id="account"><h2><?= $edit?'Edit account':'Create account' ?></h2>
<form method="post" class="filters"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $edit?'edit':'create' ?>"><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['user_id'] ?>"><?php endif; ?>
<label>Full name<input required maxlength="100" name="full_name" value="<?= e($edit['full_name']??'') ?>"></label>
<label>Email<input required type="email" maxlength="150" name="email" value="<?= e($edit['email']??'') ?>"></label>
<label>Account role<select name="role"><?php foreach (array_keys(ROLE_SESSION_NAMES) as $v): ?><option <?= $v===($edit['role_name']??'Requester')?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
<?php if ($edit): ?><label>Account status<select name="active"><option value="1">Active</option><option value="0" <?= !$edit['active']?'selected':'' ?>>Inactive</option></select></label>
<?php else: ?><label>Initial password<input type="password" name="password" required minlength="6" maxlength="72" autocomplete="new-password"></label><?php endif; ?>
<button>Save account</button><a href="users.php">Cancel</a></form></section><?php endif; ?>
<section class="panel"><form class="filters" method="get"><label>Search name or email<input name="q" maxlength="120" value="<?= e($q) ?>"></label><label>Role<select name="role"><option value="">All roles</option><?php foreach(array_keys(ROLE_SESSION_NAMES) as $v): ?><option <?= $v===$roleFilter?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label><button>Search</button></form></section>
<section class="panel"><h2>Accounts</h2><?php if (!$rows): ?><p>No matching accounts.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Name / email</th><th>Role</th><th>Status</th><th>Created</th><th>Last login</th><th>Manage</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['full_name']) ?><br><small><?= e($r['email']) ?></small></td><td><?= e($r['role_name']) ?></td><td><?= $r['active']?'Active':'Inactive' ?></td><td><?= e($r['created_at']) ?></td><td><?= e($r['last_login_at']??'Not recorded') ?></td><td><a href="?edit=<?= (int)$r['user_id'] ?>#account">Edit</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<nav>Page <?= $page ?> of <?= $pages ?> <?php foreach ([-1=>'Previous',1=>'Next'] as $step=>$label): if ($page+$step<1||$page+$step>$pages) continue; ?><a href="?<?= e(http_build_query(['page'=>$page+$step,'role'=>$roleFilter,'q'=>$q])) ?>"><?= $label ?></a> <?php endforeach; ?></nav></section>
<?php require __DIR__.'/../includes/footer.php';
