import assert from 'node:assert/strict';
import test from 'node:test';
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import ts from 'typescript';
import { applyKeuanganAccountsContract } from '../api/tools/keuangan-accounts-contract.mjs';

const require = createRequire(import.meta.url);
const React = require('react');
const { renderToStaticMarkup } = require('react-dom/server');
const navigation = { useRouter: () => ({ refresh() {} }), usePathname: () => '/admin/keuangan/akun' };
const styles = new Proxy({}, { get: (_, key) => String(key) });
function load(file, stubs = {}) {
  const context = { exports: {}, URLSearchParams, TextEncoder, require(name) {
    if (name in stubs) return stubs[name];
    if (name.endsWith('.module.css')) return { default: styles };
    if (name === 'next/link') return { default: ({ href, children, ...props }) => React.createElement('a', { href, ...props }, children) };
    if (name === 'next/navigation') return navigation;
    return require(name);
  }};
  vm.runInNewContext(ts.transpileModule(readFileSync(file, 'utf8'), {
    compilerOptions: { module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.ReactJSX },
  }).outputText, context);
  return context.exports;
}
const AccountList = load('modules/keuangan/components/FinanceAccounts.tsx', {
  '@/lib/api-problem': { describeApiProblem: () => 'Fixture error' },
}).FinanceAccounts;
const editable = { id: 'finance-one', name: 'Bendahara fixture', code: 'SIP-2', active: true,
  roles: ['treasurer'], roleLabel: 'Bendahara SIP', canEdit: true, restriction: null, version: 'a'.repeat(64) };
const shared = { ...editable, id: 'shared-one', name: 'Shared fixture', code: 'SHARED-001',
  canEdit: false, restriction: 'Akun ini dipakai lintas modul. Kelola melalui Core.', version: null };
const data = { items: [editable, shared], page: 1, pages: 1, total: 2, readOnly: false };

test('account list offers edits only for dedicated editable accounts and never renders password values', () => {
  const html = renderToStaticMarkup(React.createElement(AccountList, { data, search: '' }));
  assert.match(html, /Daftar akun Keuangan/);
  assert.match(html, /Ubah ID atau password Bendahara fixture/);
  assert.doesNotMatch(html, /Ubah ID atau password Shared fixture/);
  assert.match(html, /dipakai lintas modul/);
  assert.match(html, /Password lama tetap dirahasiakan/);
  assert.doesNotMatch(html, /password_hash|original-fixture-password|value="a{64}"/);
});

test('inactive Finance listing hides all credential actions', () => {
  const html = renderToStaticMarkup(React.createElement(AccountList, { data: { ...data, readOnly: true }, search: '' }));
  assert.match(html, /modul Keuangan belum aktif/);
  assert.doesNotMatch(html, /aria-label="Ubah ID atau password/);
});

test('account search and pagination retain the full encoded query and show empty results', () => {
  const html = renderToStaticMarkup(React.createElement(AccountList, { data: { ...data, page: 2, pages: 3 }, search: 'Bendahara & SIP' }));
  assert.match(html, /search=Bendahara\+%26\+SIP&amp;page=1/);
  assert.match(html, /search=Bendahara\+%26\+SIP&amp;page=3/);
  const empty = renderToStaticMarkup(React.createElement(AccountList, { data: { ...data, items: [], total: 0 }, search: 'Missing' }));
  assert.match(empty, /Belum ada akun Keuangan yang cocok/);
});

test('Finance shell displays the account menu only with the explicit Superadmin flag', () => {
  const Shell = load('modules/keuangan/components/FinanceShell.tsx', {
    '@/lib/number-format': { formatNumericText: String },
  }).FinanceShell;
  const props = { name: 'Fixture user', role: 'Admin Keuangan', showCore: false, pendingApprovals: 0,
    permissions: { readApprovals: true, readMasters: true, writeExpenses: true, writeMasters: true, manageAccounts: true } };
  assert.doesNotMatch(renderToStaticMarkup(React.createElement(Shell, props)), /Daftar Akun/);
  assert.match(renderToStaticMarkup(React.createElement(Shell, { ...props, showAccounts: true })), /Daftar Akun/);
});

function accountPage(session, api) {
  return load('modules/keuangan/pages/accounts.tsx', {
    'next/navigation': { notFound() { throw new Error('not-found'); }, redirect(url) { throw new Error('redirect:' + url); } },
    '@/lib/auth': { getSession: async () => session },
    '@/lib/api': { ApiError: class extends Error {} },
    '../api/accounts': { getFinanceAccounts: api },
    '../components/FinanceAccounts': { FinanceAccounts: AccountList },
  }).default;
}

test('direct account page navigation denies non-Superadmin before requesting the list', async () => {
  let requested = false;
  const Page = accountPage({ isSuperadmin: false }, async () => { requested = true; return data; });
  await assert.rejects(() => Page({ searchParams: Promise.resolve({}) }), /not-found/);
  assert.equal(requested, false);
});

test('unauthenticated account page redirects to login before accessing the list', async () => {
  const Page = accountPage(null, async () => { throw new Error('must not request'); });
  await assert.rejects(() => Page({ searchParams: Promise.resolve({}) }), /redirect:\/admin\/login/);
});

test('Superadmin page requests only the supplied account filter and page', async () => {
  let args;
  const Page = accountPage({ isSuperadmin: true }, async (...values) => { args = values; return data; });
  const rendered = await Page({ searchParams: Promise.resolve({ search: 'Bendahara', page: '2' }) });
  assert.deepEqual(args, ['Bendahara', '2']);
  assert.match(renderToStaticMarkup(rendered), /Bendahara fixture/);
});

test('credential contract marks password input write-only and keeps private response fields explicit', () => {
  const document = { components: { schemas: {} }, paths: {} };
  applyKeuanganAccountsContract(document);
  const patch = document.paths['/api/v1/keuangan/accounts/{id}'].patch;
  const input = patch.requestBody.content['application/json'].schema;
  assert.deepEqual(input.required, ['version', 'code']);
  assert.equal(input.additionalProperties, false);
  assert.equal(input.properties.password.writeOnly, true);
  assert.equal(input.properties.password_confirmation.writeOnly, true);
  assert.equal(input.properties.password.minLength, 12);
  assert.equal(input.properties.password.maxLength, 72);
  assert.equal(document.components.schemas.FinanceAccount.properties.password, undefined);
  assert.equal(document.components.schemas.FinanceAccount.properties.password_hash, undefined);
  assert.match(patch.description, /Superadmin only/);
});
