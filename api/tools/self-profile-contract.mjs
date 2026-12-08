export function applySelfProfileContract(document) {
  document.components.securitySchemes.sipSession ??= {
    type: 'apiKey', in: 'cookie', name: 'sip_session',
    description: 'Opaque HttpOnly Core session cookie; not readable by frontend JavaScript.',
  };
  const errors = {
    401: {description: 'Unauthenticated or inactive account'},
    403: {description: 'Restricted session or disallowed cookie Origin'},
    422: {description: 'Invalid profile, password or confirmation'},
    429: {description: 'Too many attempts'},
  };
  const security = [{bearerAuth: []}, {sipSession: []}];
  const json = schema => ({'application/json': {schema}});
  document.paths['/api/v1/auth/profile'] = {patch: {
    tags: ['Core'], summary: 'Update the signed-in account name', security,
    description: 'Active Core/Sanctum session required. Used by the Finance profile menu. The account is taken from the authenticated session, never a client ID. Only name is written; code, email, roles, credentials and access remain unchanged, and extra body fields cannot alter them. Contributor-only session restrictions remain enforced. Cookie mutations require an allowed Origin. 10 attempts per minute.',
    requestBody: {required: true, content: json({
      type: 'object', required: ['name'],
      properties: {name: {type: 'string', minLength: 1, maxLength: 191, description: 'Trimmed nonempty display name for the shared SIPERP account.'}},
    })},
    responses: {
      200: {
        description: 'Own account name updated',
        headers: {'Cache-Control': {schema: {type: 'string', enum: ['no-store, private']}}},
        content: json({type: 'object', required: ['data'], properties: {
          data: {type: 'object', additionalProperties: false, required: ['userId', 'name', 'code'], properties: {
            userId: {type: 'string'}, name: {type: 'string'}, code: {type: 'string', readOnly: true},
          }},
        }}),
      },
      ...errors,
    },
  }};
  document.paths['/api/v1/auth/password'] = {put: {
    tags: ['Core'], summary: 'Change the signed-in account password', security,
    description: 'Requires the current password, matching confirmation, and a different new password of at least 12 characters and at most 72 UTF-8 bytes. Password is hashed. Other personal-access-token sessions are revoked; current authenticated token remains valid. No client account ID is accepted for changing another user. Existing active-user, contributor session, Origin and 5/minute throttle rules remain in effect.',
    requestBody: {required: true, content: json({
      type: 'object', required: ['current_password', 'password', 'password_confirmation'],
      properties: {
        current_password: {type: 'string', minLength: 1, writeOnly: true},
        password: {type: 'string', minLength: 12, maxLength: 72, writeOnly: true, description: 'Also limited to 72 UTF-8 bytes.'},
        password_confirmation: {type: 'string', writeOnly: true},
      },
    })},
    responses: {
      200: {description: 'Password changed and other sessions revoked', content: json({
        type: 'object', properties: {data: {type: 'object', properties: {message: {type: 'string'}}}},
      })},
      ...errors,
    },
  }};
}
