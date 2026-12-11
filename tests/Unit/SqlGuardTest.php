<?php

use Tackle\Support\SqlGuard;

it('does not count a WHERE inside a string as a clause', function () {
    expect(SqlGuard::hasWhere("UPDATE users SET name = 'WHERE'"))->toBeFalse()
        ->and(SqlGuard::hasWhere('UPDATE users SET name = "WHERE"'))->toBeFalse()
        ->and(SqlGuard::hasWhere('UPDATE users SET name = 1 -- WHERE id = 2'))->toBeFalse()
        ->and(SqlGuard::hasWhere('UPDATE users SET name = 1 /* WHERE */'))->toBeFalse()
        ->and(SqlGuard::hasWhere('UPDATE users SET name = 1 WHERE id = 2'))->toBeTrue();
});

it('accepts a single read-only select', function () {
    expect(SqlGuard::isSingleReadOnlyStatement('SELECT * FROM users'))->toBeTrue()
        ->and(SqlGuard::isSingleReadOnlyStatement('SELECT id FROM users WHERE id = 1'))->toBeTrue()
        ->and(SqlGuard::isSingleReadOnlyStatement('SELECT * FROM users;'))->toBeTrue();
});

it('refuses a second statement', function () {
    expect(SqlGuard::isSingleReadOnlyStatement('SELECT * FROM users; DROP TABLE users'))->toBeFalse()
        ->and(SqlGuard::readOnlyRefusal('SELECT * FROM users; DROP TABLE users'))
        ->toContain('one statement at a time');
});

it('refuses a select that writes', function () {
    expect(SqlGuard::isSingleReadOnlyStatement("SELECT * FROM users INTO OUTFILE '/tmp/users.csv'"))->toBeFalse()
        ->and(SqlGuard::readOnlyRefusal("SELECT * FROM users INTO OUTFILE '/tmp/users.csv'"))
        ->toContain('writes a result to a file');
});

it('refuses a statement that is not a select', function () {
    expect(SqlGuard::isSingleReadOnlyStatement('DROP TABLE users'))->toBeFalse()
        ->and(SqlGuard::readOnlyRefusal('DROP TABLE users'))->toContain('Only SELECT queries');
});

it('does not let a string literal smuggle a statement past the check', function () {
    // The semicolon is inside a literal, so the statement really is one.
    expect(SqlGuard::isSingleReadOnlyStatement("SELECT * FROM users WHERE note = 'a; b'"))->toBeTrue();
});
