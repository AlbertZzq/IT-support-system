<?php
function audit_event(PDO $p, ?array $actor, string $action, string $entity, ?string $target, string $summary, string $result='Success'): void
{
    auto_query($p,'INSERT INTO audit_events(actor_id,actor_name,action,entity,target,result,summary,request_ip)
        VALUES(?,?,?,?,?,?,?,@workflow_request_ip)',[$actor['user_id']??null,$actor['full_name']??'Unauthenticated',$action,$entity,$target,$result,$summary]);
}

function access_failure(string $entity, ?string $target, string $reason): void
{
    // A denied ticket write can already hold locks. Roll it back before recording the denial.
    $p=db();
    if ($p->inTransaction()) { $p->rollBack(); }
    audit_event($p,current_user(),'Permission Denied',$entity,$target,$reason,'Failure');
}

function admin_transaction(PDO $p, callable $work): mixed
{
    $p->beginTransaction();
    try { $value=$work(); $p->commit(); return $value; }
    catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); throw $e; }
}

function site_settings(PDO $p): array
{
    return $p->query('SELECT * FROM system_settings WHERE id=1')->fetch();
}

function account_profile(array $input): array
{
    $name=is_string($input['full_name']??null)?trim($input['full_name']):'';
    $email=is_string($input['email']??null)?strtolower(trim($input['email'])):'';
    if ($name==='' || mb_strlen($name)>100 || strlen($email)>150 || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid name and email within the stated limits.');
    }
    return [$name,$email];
}

function create_account(PDO $p, array $input, string $role, ?array $actor): int
{
    [$name,$email]=account_profile($input);
    $password=$input['password']??null;
    if (!is_string($password) || strlen($password)<6 || strlen($password)>72 || str_contains($password,"\0")) {
        throw new InvalidArgumentException('Password must contain 6 to 72 bytes and no null characters.');
    }
    if (!isset(ROLE_SESSION_NAMES[$role]) || ($role!=='Requester' && ($actor['role_name']??'')!=='Administrator')) {
        throw new InvalidArgumentException('Invalid account role.');
    }
    $rid=auto_query($p,'SELECT role_id FROM roles WHERE role_name=?',[$role])->fetchColumn();
    auto_query($p,'INSERT INTO users(full_name,email,password,role_id) VALUES(?,?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT),$rid]);
    $id=(int)$p->lastInsertId();
    audit_event($p,$actor??['user_id'=>$id,'full_name'=>$name],'Account Created','User',(string)$id,'Created '.$role.' account.');
    return $id;
}

// Serialize account administration, including concurrent demotions of different admins.
function save_account(PDO $p, array $actor, array $input): void
{
    $p->query("SELECT role_id FROM roles WHERE role_name='Administrator' FOR UPDATE")->fetchColumn();
    $admin=auto_query($p,"SELECT u.* FROM users u JOIN roles USING(role_id) WHERE user_id=? AND active=1 AND role_name='Administrator' FOR UPDATE",[$actor['user_id']])->fetch();
    if (!$admin || $admin['session_version']!=$actor['session_version']) throw new DomainException('Administrator access has changed. Sign in again.');
    $role=$input['role']??null;
    if (!is_string($role)||!isset(ROLE_SESSION_NAMES[$role])) throw new InvalidArgumentException('Select a supported role.');
    if (($input['action']??'')==='create') { create_account($p,$input,$role,$actor); return; }
    if (($input['action']??'')!=='edit' || !in_array($input['active']??null,['0','1'],true)) throw new InvalidArgumentException('Invalid account action.');
    $id=filter_var($input['id']??null,FILTER_VALIDATE_INT);
    $old=auto_query($p,'SELECT u.*,role_name FROM users u JOIN roles USING(role_id) WHERE user_id=? FOR UPDATE',[$id])->fetch();
    if (!$old) throw new InvalidArgumentException('Account not found.');
    [$name,$email]=account_profile($input);
    $active=(int)$input['active'];
    if ($old['active'] && $old['role_name']==='Administrator' && (!$active || $role!=='Administrator') &&
        (int)$p->query("SELECT COUNT(*) FROM users JOIN roles USING(role_id) WHERE active=1 AND role_name='Administrator'")->fetchColumn()<=1) {
        throw new DomainException('The last active administrator must remain active and retain the Administrator role.');
    }
    $roleChanged=$role!==$old['role_name']; $statusChanged=$active!==(int)$old['active'];
    auto_query($p,'UPDATE users SET full_name=?,email=?,role_id=(SELECT role_id FROM roles WHERE role_name=?),active=?,session_version=session_version+? WHERE user_id=?',[$name,$email,$role,$active,(int)($roleChanged||$statusChanged),$id]);
    if ($roleChanged) audit_event($p,$actor,'Role Changed','User',(string)$id,$old['role_name'].' -> '.$role);
    if ($statusChanged) audit_event($p,$actor,$active?'Account Reactivated':'Account Deactivated','User',(string)$id,$active?'Inactive -> Active':'Active -> Inactive');
    if ($name!==$old['full_name'] || $email!==$old['email']) audit_event($p,$actor,'Profile Updated','User',(string)$id,'Account contact or display details changed.');
}
