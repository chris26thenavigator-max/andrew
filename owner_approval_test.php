<?php
require_once __DIR__ . '/session.php';

function assertApprovalState(bool $expected, bool $actual, string $label): void {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

assertApprovalState(true, requires_approval_for_login(['role' => 'owner', 'is_active' => 0]), 'owner pending approval should require approval');
assertApprovalState(false, requires_approval_for_login(['role' => 'owner', 'is_active' => 1]), 'approved owner should be allowed');
assertApprovalState(false, requires_approval_for_login(['role' => 'customer', 'is_active' => 0]), 'customer should not require owner approval');

echo "PASS: owner approval checks\n";
