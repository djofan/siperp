export function applyKeuanganAccountsContract(document) {
  const object = (properties, required = Object.keys(properties)) => ({type: 'object', additionalProperties: false, properties, required});
  const id = {type: 'string', maxLength: 191};
  const version = {type: 'string', pattern: '^[a-f0-9]{64}$', description: 'Opaque HMAC concurrency token; changes when this account code/password changes. Not a password hash.'};
  const account = object({
    id, name: {type: 'string'}, code: {type: 'string'}, active: {type: 'boolean'},
    roles: {type: 'array', items: {type: 'string'}}, roleLabel: {type: 'string'},
    canEdit: {type: 'boolean'}, restriction: {type: ['string', 'null']},
    version: {...version, type: ['string', 'null']},
  });
  document.components.schemas.FinanceAccount = account;
  const json = schema => ({'application/json': {schema}});
  const errors = Object.fromEntries([
    [401, 'Unauthenticated or inactive actor'], [403, 'Not Superadmin, protected/shared account or inactive module'],
    [404, 'Target not in Finance'], [409, 'Credential version changed; refresh before retrying'],
    [422, 'Invalid, reserved or occupied login code; invalid password; unknown fields or unchanged form'],
    [429, 'Rate limited'],
  ].map(([code, description]) => [code, {description}]));
  const common = {tags: ['Keuangan'], security: [{bearerAuth: []}]};
  document.paths['/api/v1/keuangan/accounts'] = {get: {
    ...common, summary: 'Superadmin-only Finance account list',
    description: 'Read-only, private/no-store, fixed page size 25. Returns only identities granted Finance access, never passwords or hashes. Admin Core, shared-module and unsupported-role accounts are listed as noneditable. An inactive Finance module can be viewed but not edited.',
    parameters: [
      {name: 'search', in: 'query', schema: {type: 'string', maxLength: 100}},
      {name: 'page', in: 'query', schema: {type: 'integer', minimum: 1, maximum: 100000}},
    ],
    responses: {200: {description: 'Finance account page', content: json(object({data: object({
      items: {type: 'array', items: {$ref: '#/components/schemas/FinanceAccount'}},
      page: {type: 'integer', minimum: 1}, pages: {type: 'integer', minimum: 1},
      total: {type: 'integer', minimum: 0}, readOnly: {type: 'boolean'},
    })}))}, ...errors},
  }};
  document.paths['/api/v1/keuangan/accounts/{id}'] = {patch: {
    ...common, summary: 'Change only a dedicated Finance account login code and/or password',
    description: 'Core-owned credential operation, Superadmin only, active module, 5 attempts/minute. Rechecks scope and opaque version under row locks. Rejects self/Superadmin, Core admins, shared-module accounts and unknown fields. Code normalizes to uppercase, is globally unique across primary codes and login aliases, and cannot use SASIP/AMSIP/KZ/ARCH- prefixes. Changing code retires only this target identity login aliases; database user ID, roles, names, activation, expenses and approvals remain unchanged. Optional new password must be confirmed, 12+ characters and at most 72 UTF-8 bytes. Revokes only target sessions and audits without password/hash material. No migration or creation/deletion of users.',
    parameters: [{name: 'id', in: 'path', required: true, schema: id}],
    requestBody: {required: true, content: json(object({
      version, code: {type: 'string', minLength: 3, maxLength: 32, pattern: '^[A-Za-z0-9][A-Za-z0-9_-]{2,31}$', description: 'Letters-only IDs such as Admin or Bendahara are allowed; digits and punctuation are optional. Case insensitive, stored uppercase, globally unique.'},
      password: {type: 'string', minLength: 12, maxLength: 72, writeOnly: true, description: 'Also limited to 72 UTF-8 bytes. Omit to keep the existing password.'},
      password_confirmation: {type: 'string', writeOnly: true},
    }, ['version', 'code']))},
    responses: {200: {description: 'Account credentials changed', content: json(object({data: object({
      account: {$ref: '#/components/schemas/FinanceAccount'}, message: {type: 'string'},
    })}))}, ...errors},
  }};
}
