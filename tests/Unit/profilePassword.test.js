import { test } from 'node:test';
import assert from 'node:assert/strict';
import { passwordStrength } from '../../resources/js/lib/profilePassword.js';

test('empty and short passwords never receive the strongest rating', () => {
    assert.equal(passwordStrength('', '').score, 0);
    assert.ok(passwordStrength('a1!', 'old').score < 4);
});

test('strong passwords support Arabic and do not rate reused passwords as strongest', () => {
    assert.equal(passwordStrength('كلمةالمرور123!', 'old').score, 4);
    assert.ok(passwordStrength('كلمةالمرور123!', 'كلمةالمرور123!').score < 4);
});

test('the minimum is ten characters with letters and numbers, as the server asks', () => {
    assert.equal(passwordStrength('river7sto', 'old').checks[0], false);
    assert.deepEqual(passwordStrength('river7stone', 'old').checks.slice(0, 3), [true, true, true]);
    assert.equal(passwordStrength('5839201746', 'old').checks[1], false);
    assert.equal(passwordStrength('riverstone', 'old').checks[2], false);
});
