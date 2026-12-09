// Write-capable browser suites must target a separate, loopback QA installation.
const base = (process.env.IT_TEST_BASE_URL || '').replace(/\/$/, '');
const database = process.env.IT_DB_NAME || '';
if (!/^it_support_(qa|demo)_[a-z0-9_]+$/.test(database) ||
    !/^http:\/\/(127\.0\.0\.1|localhost):[0-9]+\/it_support_system$/.test(base)) {
  throw new Error('Set IT_DB_NAME and IT_TEST_BASE_URL for the isolated test server (see README).');
}
function password(role) {
  const value = process.env['IT_TEST_' + role + '_PASSWORD'];
  if (!value) throw new Error('Missing test credential for ' + role);
  return value;
}
module.exports = {base, database, password};
