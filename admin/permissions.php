<?php
require_once __DIR__.'/../includes/functions.php';
require_role('Administrator'); $pageTitle='Permissions';
if ($_SERVER['REQUEST_METHOD']!=='GET') { header('Allow: GET'); http_response_code(405); exit('Permissions are read-only.'); }
$matrix=[
 'Ticket visibility'=>['All tickets','Assigned tickets only','Own tickets only'],
 'Create a support request'=>['No','No','Yes'],
 'Assignment, priority and due date'=>['Manage','No','No'],
 'Workflow updates'=>['Manage allowed transitions','Start work or resolve assigned tickets','Confirm closure or reopen own tickets'],
 'Public comments'=>['All tickets','Assigned tickets','Own tickets'],
 'Private notes and evidence'=>['Staff access','Assigned tickets only','No staff notes; own public evidence only'],
 'Knowledge articles'=>['Create, edit, publish and archive','Read published articles','Read published articles and record self-service resolution'],
 'Notifications'=>['Personal inbox','Personal inbox','Personal inbox'],
 'Reports, audit and security'=>['System-wide','No','No'],
 'Accounts, automation and settings'=>['Manage','No','No']
];
require __DIR__.'/../includes/header.php'; ?>
<div class="page-heading"><div><p class="eyebrow">Administration</p><h1>Permissions</h1><p class="muted">Read-only overview of the server-enforced roles. Ticket access also requires ownership or assignment.</p></div></div>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Capability</th><th>Administrator</th><th>Technician</th><th>Requester</th></tr></thead><tbody><?php foreach ($matrix as $name=>$row): ?><tr><th scope="row"><?= e($name) ?></th><?php foreach($row as $v): ?><td><?= e($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php';
