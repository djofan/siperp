export function applySeoContract(document) {
  const headers = {'X-Robots-Tag': {description: 'All API responses are excluded from search indexing; authentication remains enforced independently.', schema: {type: 'string', example: 'noindex, nofollow, noarchive'}}};
  document.paths['/api/v1/seo/sitemap'] = { get: {
    tags: ['Core'], summary: 'Published public URLs for the search-engine sitemap',
    description: 'Anonymous, read-only, rate limited. Active public modules only; published news/articles/entries, active/completed campaigns and public nonsimulation courses. Excludes private recipients, drafts, preview records, cohort courses, admin/auth/payment URLs and redirect-only pages. Stable pagination across sources. No user, donor, document or transaction fields.',
    parameters: [
      { name: 'page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 1000000, default: 1 } },
      { name: 'per_page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 1000, default: 1000 } },
    ],
    responses: {
      200: { description: 'Sitemap URL paths and optional real modification dates', headers, content: { 'application/json': { schema: {
        type: 'object', required: ['data', 'modules', 'current_page', 'last_page', 'total'], properties: {
          data: { type: 'array', items: { type: 'object', additionalProperties: false, required: ['path', 'lastModified'], properties: {
            path: { type: 'string', pattern: '^/' }, lastModified: { type: ['string', 'null'], format: 'date-time' },
          } } },
          modules: { type: 'array', items: { type: 'string' } }, current_page: { type: 'integer' }, last_page: { type: 'integer' }, total: { type: 'integer' },
        },
      } } } },
      422: { description: 'Invalid pagination', headers }, 429: { description: 'Rate limited', headers },
    },
  } };
}
