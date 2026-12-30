<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('users.view');
$search = query_text('q');
$status = query_text('status');
$page = page_number();
$result = list_users($actor, $search, $status, $page);
page_start($actor, 'Sign-in accounts', 'settings', 'users', ['intro' => 'The people who can sign in, and what each may do.', 'actions' => can($actor, 'users.manage') ? link_button('Add account', '/settings/user.php', '', 'plus') : '']);
echo filter_bar(filter_field('q', 'Name or sign-in name', $search, 'search') . select_field('status', 'Status', ['' => 'All', 'active' => 'Active', 'disabled' => 'Disabled'], $status), $search . $status !== '', '/settings/users.php');
$rows = array_map(fn ($user) => ['<a href="/settings/user.php?id=' . e($user['public_id']) . '">' . e($user['name']) . '</a>', e($user['login_identifier']), e($user['role_names'] ?? 'None'),
    ($user['status'] === 'active' ? badge('Active', 'good') : badge('Disabled', 'bad')) . ($user['must_change_password'] ? ' ' . badge('Temporary password', 'warn') : ''), e(local_time($user['last_login_at']))], $result['items']);
echo card('', ($rows ? data_table(['Name', 'Sign-in name', 'Roles', 'Status', 'Last sign-in'], $rows, ['caption' => 'Sign-in accounts']) : empty_state('No accounts match', 'Change the filters or clear them.', '', 'search'))
    . pagination($page, $result['pages'], ['q' => $search, 'status' => $status]), '', 'card-table');
page_end($actor, 'settings');
