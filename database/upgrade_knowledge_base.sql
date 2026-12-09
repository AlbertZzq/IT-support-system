-- XAMPP MariaDB 10.4+. Import after the existing application schema.
-- Select the intended database explicitly before running this file.
ALTER TABLE knowledge_base
    ADD COLUMN IF NOT EXISTS problem_description TEXT NULL,
    ADD COLUMN IF NOT EXISTS status ENUM('Draft','Published','Archived') NOT NULL DEFAULT 'Published',
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
-- Existing articles were public before Phase 5. New work starts as a draft.
ALTER TABLE knowledge_base ALTER COLUMN status SET DEFAULT 'Draft';

CREATE TABLE IF NOT EXISTS kb_feedback (
    kb_id INT NOT NULL,
    user_id INT NOT NULL,
    helpful TINYINT(1) NULL,
    solved_at DATETIME NULL,
    PRIMARY KEY (kb_id, user_id),
    FOREIGN KEY (kb_id) REFERENCES knowledge_base(kb_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Keep authored titles, solutions, IDs and ticket categories intact.
UPDATE knowledge_base SET problem_description = CASE title
    WHEN 'Basic network checks' THEN 'Your device cannot connect to the office Wi-Fi, or the connection drops during use.'
    WHEN 'Printer connection checklist' THEN 'A print job does not reach the expected printer.'
    WHEN 'Account access checklist' THEN 'Your organization account rejects your password or appears locked.'
    WHEN 'Software troubleshooting' THEN 'An application freezes or closes unexpectedly while you work.'
    WHEN 'Hardware troubleshooting' THEN 'A device will not power on or respond when connected.'
    WHEN 'VPN connection checklist' THEN 'You can reach the internet but cannot connect to your workplace through the VPN.'
    END
WHERE problem_description IS NULL AND title IN ('Basic network checks','Printer connection checklist','Account access checklist','Software troubleshooting','Hardware troubleshooting','VPN connection checklist');

-- Expand only the original one-sentence seed instructions. Never replace an editor's changes.
UPDATE knowledge_base SET solution_text = CONCAT_WS(CHAR(10),
    'Check whether another device on the same office Wi-Fi can open an approved website.',
    'Disconnect and reconnect your device to the correct network. Do not restart shared network equipment.',
    'If the connection still drops, record the network name, location and time for support.')
WHERE title='Basic network checks' AND solution_text='Try reconnecting to Wi-Fi, restarting the router if permitted, and checking whether other devices have the same issue.';
UPDATE knowledge_base SET solution_text = CONCAT_WS(CHAR(10),
    'Read the printer display for a paper or toner warning. Do not open hot or moving parts.',
    'Confirm that the printer is powered on and connected by cable or Wi-Fi.',
    'Select the correct printer by name and send a single test page.')
WHERE title='Printer connection checklist' AND solution_text='Check paper, ink or toner, the printer cable or Wi-Fi connection, and whether the printer is set as the default device.';
UPDATE knowledge_base SET solution_text = CONCAT_WS(CHAR(10),
    'Check your account name, keyboard layout and Caps Lock before trying again.',
    'If the password is forgotten, use the approved password reset link on the official sign-in page.',
    'If the account is locked, stop retrying and contact support with the displayed error. Do not include a password.')
WHERE title='Account access checklist' AND solution_text='Try resetting the password and check whether Caps Lock is enabled or the account may be locked.';
UPDATE knowledge_base SET solution_text = CONCAT_WS(CHAR(10),
    'Save your work and close the application normally.',
    'Reopen the application with a blank document to see whether the problem is file-specific.',
    'If it still fails, note the application version and exact error before contacting support.')
WHERE title='Software troubleshooting' AND solution_text='Close and reopen the application, restart the computer, and note any error message.';
UPDATE knowledge_base SET solution_text = CONCAT_WS(CHAR(10),
    'Check the power indicator and inspect the external cable without opening the device.',
    'Reconnect a loose external cable only if it is undamaged. Do not use damaged cables.',
    'Record the asset tag, light pattern and any recent changes. Ask IT before replacing components.')
WHERE title='Hardware troubleshooting' AND solution_text='Check power and cable connections, restart the device, and describe any unusual lights or sounds.';

INSERT INTO knowledge_base (category_id, title, problem_description, solution_text, status)
SELECT c.category_id, s.title, s.problem, s.steps, 'Published'
FROM (
    SELECT 'Printer Issue' AS category, 'Clear a stalled print job' AS title,
    'Windows lists the printer as online, but your document stays in the print queue.' AS problem,
    CONCAT_WS(CHAR(10),'Open Printers & scanners in Windows Settings and select the printer named on the device.',
    'Open the print queue. Cancel only your own stalled job; do not clear other people\'s documents.',
    'Try one test page. If it still stalls, report the printer name, job time and any displayed error.') AS steps
    UNION ALL SELECT 'Software Issue', 'Recover an unresponsive Windows application',
    'One application says Not responding, but the rest of the Windows desktop still works.',
    CONCAT_WS(CHAR(10),'Wait a minute if a large file is still loading. Save work in other applications.',
    'Try closing the affected application normally. If it remains frozen, use Task Manager to end only that application; unsaved changes may be lost.',
    'Reopen it without the original document. Note whether a blank document works before contacting support.')
    UNION ALL SELECT 'Account Issue', 'Sign in after replacing your MFA phone',
    'Your password works, but the sign-in prompt is sent to an old phone.',
    CONCAT_WS(CHAR(10),'At the official sign-in page, choose another already registered verification method, if available.',
    'After signing in, open your organization security settings and register your new phone according to local policy.',
    'If no registered method works, contact the helpdesk for identity verification. Never share a password, recovery code or approval prompt.')
) s JOIN categories c ON c.category_name = s.category
WHERE NOT EXISTS (SELECT 1 FROM knowledge_base kb WHERE kb.title = s.title);
