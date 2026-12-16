// node --test tests/js   (also run by tests/Feature/ToolsTest.php)
const test = require('node:test');
const assert = require('node:assert/strict');
const c = require('../../public/js/tools.js');

test('profit: worked example', () => {
  const r = c.profit(8000, 10000, 45000);
  assert.equal(r.profit, 2000);
  assert.equal(r.markup, 25);
  assert.equal(r.margin, 20);
  assert.equal(r.cover, 23); // 45,000 / 2,000 = 22.5
  assert.equal(c.profit(8000, 10000, 40000).cover, 20);
  assert.equal(c.profit(8000, 7000, 1000).cover, null);
  assert.equal(c.priceFor(8000, 25), 10000);
  assert.equal(c.profit(0, 100), null);
});

test('expiry loss', () => {
  assert.deepEqual(c.expiry(100, 500, 2, 30), { left: 40, loss: 20000, perDayNeeded: 4 });
  assert.equal(c.expiry(50, 500, 5, 30).loss, 0);
  assert.deepEqual(c.expiry(10, 500, 5, 0), { left: 10, loss: 5000, perDayNeeded: null });
});

test('presumptive tax and its edges', () => {
  assert.equal(c.presumptive(11000000).band, 'below');
  assert.equal(c.presumptive(11000001).band, 'in');
  assert.equal(c.presumptive(50000000).tax, 2000000);
  assert.equal(c.presumptive(200000000).tax, 8000000);
  assert.equal(c.presumptive(200000001).band, 'above');
  assert.equal(c.presumptive(NaN), null);
});

test('sms length', () => {
  assert.equal(c.sms('a'.repeat(160)).parts, 1);
  assert.equal(c.sms('a'.repeat(161)).parts, 2);
  assert.equal(c.sms('a'.repeat(306)).parts, 2);
  assert.equal(c.sms('a'.repeat(307)).parts, 3);
  assert.equal(c.sms('€').length, 2);
  const u = c.sms('Heri ya Krismasi 🎄');
  assert.equal(u.gsm, false);
  assert.deepEqual(u.odd, ['🎄']);
  assert.equal(c.sms('🎄'.repeat(71)).parts, 2);
  assert.equal(c.sms('').parts, 0);
});

test('fee plan adds up and keeps month ends', () => {
  const p = c.plan(500000, 100000, 3, '2027-01-31', 'month', 1000);
  assert.deepEqual(p.map(x => x.amount), [134000, 134000, 132000]);
  assert.deepEqual(p.map(x => x.date), ['2027-01-31', '2027-02-28', '2027-03-31']);
  assert.equal(p.reduce((s, x) => s + x.amount, 100000), 500000);
  assert.deepEqual(c.plan(300000, 0, 3, '2027-01-04', 'week', 1000).map(x => x.date), ['2027-01-04', '2027-01-11', '2027-01-18']);
  assert.equal(c.plan(100000, 100000, 2, '2027-01-04', 'week', 1000), null);
  assert.equal(c.plan(2000, 0, 5, '2027-01-04', 'week', 1000).length, 2); // never a payment of nothing
});

test('receipt totals', () => {
  const items = [{ qty: 2, price: 3000 }, { qty: 1.5, price: 2000 }];
  assert.deepEqual(c.receipt(items, 10000), { total: 9000, due: 0, change: 1000 });
  assert.deepEqual(c.receipt(items, 4000), { total: 9000, due: 5000, change: 0 });
});
