import { applyKeuanganAccountsContract } from './keuangan-accounts-contract.mjs';
import { readFileSync, writeFileSync } from 'node:fs';
import { applySantunanContract } from './santunan-contract.mjs';
import { applyKeuanganContract } from './keuangan-contract.mjs';
import { applyKeuanganApplicationContract } from './keuangan-application-contract.mjs';
import { applyAcademyTodayContract } from './academy-today-contract.mjs';
import { applyAcademyProgressContract } from './academy-progress-contract.mjs';
import { applyTanwirTaskRecapContract } from './tanwir-task-recap-contract.mjs';
import { applyRapatContract } from './rapat-contract.mjs';
import { applyLazsipContributorContract } from './lazsip-contributor-contract.mjs';
import { applySeoContract } from './seo-contract.mjs';
import { applySipzakatContract } from './sipzakat-contract.mjs';
import { applySelfProfileContract } from './self-profile-contract.mjs';

// Preserve the existing partial Core/Academy contract as the baseline. Module
// additions live here; openapi.json is generated, never edited by hand.
const document = JSON.parse(readFileSync(new URL('../docs/openapi.base.json', import.meta.url), 'utf8'));
document.paths['/api/v1/academy/quizzes/{quizId}/review'] = {get: {
  tags:['Academy'],summary:'Review own completed, expired or missed exam',security:[{bearerAuth:[]}],
  description:'Requires an Academy participant enrolled in the published course, chapter and exam. Returns data null while an existing attempt is still usable, or before closesAt when no attempt exists. Otherwise returns snapshot (questions, answer keys, explanations, responses), attempted and completed. Existing attempts use their immutable snapshot and original deadline; missed exams use current questions with empty responses. Read-only: never creates attempts, changes scores or marks attendance. Private no-store response.',
  parameters:[{name:'quizId',in:'path',required:true,schema:{type:'string'}}],
  responses:{200:{description:'data is null or an object with snapshot, attempted and completed'},401:{description:'Unauthenticated'},403:{description:'Participant access denied'},404:{description:'Published enrolled exam not found'}},
}};
document.paths['/api/v1/academy/admin/curriculum/stats'] = {get: {
  tags:['Academy'],summary:'Admin Academy dashboard counters',security:[{bearerAuth:[]}],
  description:'Admin only. cohorts counts all cohorts; participants counts nondeleted profiles linked to active Core accounts; lessons and exams count all materials and exams, including drafts. Legacy courses, published and chapters counters remain for compatibility.',
  responses:{200:{description:'data contains integer cohorts, participants, lessons, exams and legacy courses, published, chapters'},401:{description:'Unauthenticated'},403:{description:'Not an Academy administrator'}},
}};
document.paths['/api/v1/academy/learning/lessons/{courseSlug}/{lessonSlug}'] = {get: {
  tags:['Academy'],summary:'Own published lesson details and attachments',security:[{bearerAuth:[]}],
  description:'Requires enrollment and a published course, chapter and lesson. Unreleased content has no attachments. Released lesson attachments expose only id, lessonId, title, fileUrl and fileType (nullable MIME), never storage paths. PDFs added after enrollment remain visible. File URLs enforce participant permissions separately.',
  parameters:['courseSlug','lessonSlug'].map(name=>({name,in:'path',required:true,schema:{type:'string'}})),
  responses:{200:{description:'data contains lesson and own note; lesson.attachments includes MIME fileType for distinguishing PDF from audio'},401:{description:'Unauthenticated'},403:{description:'Access denied'},404:{description:'Lesson not accessible'}},
}};
document.paths['/api/v1/academy/learning/rankings'] = {get: {
  tags:['Academy'],summary:'Own ranking among enrolled participants',security:[{bearerAuth:[]}],
  description:'total counts distinct active enrolled participants, including those without completed exams. Returns one group per enrolled cohort (legacy courses without cohort stay separate). Includes all active nondeleted participants in the same cohort, including unattempted participants. participants contains only rank, nis (nullable participant number), name, score, predicate, complete, finalCompleted, durationMs, finishedAt and isSelf. Sort by score descending, durationMs ascending, finishedAt ascending (null last), case-insensitive name alphabetically, then stable internal profile ID if names also coincide. Sequential ranks are unique. Best scoring attempt per exam is chosen, ties by duration then submission time; finishedAt is the latest such submission when all published exams are finished. Missing/unscored exams use full time limits and zero score. Contacts, answer snapshots and other cohorts are not exposed. finalCompleted is true only when all published FINAL exams in that enrollment have a completed scored attempt; absence of FINAL exams remains temporary. participants without completed exams also receive unique ranks. Uncompleted published exams count as zero in the weighted score.',
  responses:{200:{description:'Own cohort ranking groups with cohortId, courseId, title, rank, total, score, predicate, complete, finalCompleted, durationMs, finishedAt and ordered participants'},401:{description:'Unauthenticated'},403:{description:'Access denied'}},
}};
document.paths['/api/v1/academy/learning/overview'] = {get: {
  tags:['Academy'],summary:'Own learning and certificate progress',security:[{bearerAuth:[]}],
  description:'Enrollment overview includes totalQuizzes, completedQuizzes (distinct completed exams with non-null scores), legacy passedQuizzes, lesson counters and grading. certificateVisible and isEligible require a published course, at least one published FINAL exam, and all published exams having a closesAt deadline that has elapsed. Eligibility applies to every enrolled participant, including those with no completed exams. Missing deadlines keep certificates hidden. completedAt is the latest exam deadline.',
  responses:{200:{description:'Own enrollment overview; completedQuizzes is a nonnegative integer'},401:{description:'Unauthenticated'},403:{description:'Access denied'}},
}};
// Participant scoring is performed by Laravel; browser submissions cannot set the kind or score.
for (const [path, method, summary] of [
  ['/api/v1/academy/quizzes/{quizId}/attempts', 'post', 'Start or resume own exam'],
  ['/api/v1/academy/attempts/{id}', 'put', 'Save own answers or submit exam'],
  ['/api/v1/academy/quizzes/{quizId}/attempts/{id}', 'get', 'Read own exam attempt'],
]) {
  document.paths[path] = { [method]: {
    tags: ['Academy'], summary, security: [{ bearerAuth: [] }],
    description: 'Server grades using snapshotted kind DAILY/WEEKLY/FINAL. Correct answers receive full question weight; incorrect nonempty valid selections receive half weight for DAILY/WEEKLY and zero for FINAL. Blank answers receive zero. MULTIPLE requires the exact set for full credit. Existing completed attempts are not recalculated. Legacy unfinished snapshots without kind use current exam kind. Answer keys remain hidden for unfinished attempts; the owner can review them immediately after completion.',
    parameters: [...path.matchAll(/\{(\w+)\}/g)].map(match => ({name:match[1],in:'path',required:true,schema:{type:'string'}})),
    responses: { [method === 'post' ? 201 : 200]: {description:method === 'get' ? 'Own attempt; answers snapshot includes optional kind enum DAILY/WEEKLY/FINAL, questions and responses. Correct-answer fields and explanations are omitted while the attempt is unfinished.' : 'Attempt started or answers saved; grading is server-controlled'},401:{description:'Unauthenticated'},403:{description:'Not permitted or unavailable'},404:{description:'Not found'},409:{description:'Retake not allowed'},422:{description:'Invalid answers'}},
  } };
}
const image = {
  type: ['string', 'null'], maxLength: 191,
  pattern: '^/uploads/sarsip/[a-fA-F0-9-]{36}\\.(?:jpg|png|webp|gif|bmp|avif)$',
  description: 'Image URL returned by the authenticated SARSIP upload endpoint. Null uses the built-in illustration. Omission on update preserves the saved photo for older clients.',
};
const fields = {
  headline: { type: 'string', minLength: 1, maxLength: 191 },
  description: { type: 'string', minLength: 1, maxLength: 10000 },
  contact: { type: ['string', 'null'], maxLength: 191 },
  heroImage: image,
};
document.components.schemas.SarsipProfile = {
  type: 'object', additionalProperties: false,
  required: ['id', ...Object.keys(fields)],
  properties: { id: { type: 'string' }, ...fields },
};
document.components.schemas.SarsipProfileUpdate = {
  type: 'object', required: ['headline', 'description'], properties: fields,
};
document['x-lazsip-campaign-target'] = { field: 'targetAmount', required: false, nullable: true, minimum: 0, maximum: 2147483647, description: 'Campaign target is optional. Missing on create, null and zero mean no target (stored and returned as zero). Missing on update preserves existing target. Donations remain available without a target.' };

document.paths['/api/v1/lazsip/admin/transactions/{source}/{id}'] = { delete: { summary: 'Delete a test donation or zakat ledger record (LAZSIP admin or Superadmin)', description: 'Requires confirmationCode matching tracking code (legacy: ID), and accepted testTransaction acknowledgement, including Production tests. Does not call iPaymu or refund. Blocks active session creation/email delivery and Core-reconciled payments. Removes receipts and orphan zakat details, preserves donor/campaign and idempotency tombstones, and logs administrator deletion without donor PII. Limited to 10/minute.', parameters: [{name:'source',in:'path',required:true,schema:{type:'string',enum:['payment','legacy-donation','zakat']}},{name:'id',in:'path',required:true,schema:{type:'string'}}], requestBody:{required:true,content:{'application/json':{schema:{type:'object',required:['confirmationCode','testTransaction'],properties:{confirmationCode:{type:'string',maxLength:191},testTransaction:{type:'boolean',const:true}}}}}},responses:{200:{description:'Test transaction deleted; no-store, private'},401:{description:'Authentication required'},403:{description:'LAZSIP admin or Superadmin required'},404:{description:'Unknown source or LAZSIP transaction'},409:{description:'Reconciled or busy transaction'},422:{description:'Missing acknowledgement or mismatching confirmation code'}} } };

const json = schema => ({ 'application/json': { schema } });

document.paths['/api/v1/bantuan/reports/full'] = {
  get: {
    summary: 'Export complete Bantuan report for module admin, Superadmin and Call Center',
    description: 'Uses application listing filters and access scope. Each row includes intakeType (new/returning/other). Each status is the current persisted bantuan_applications.status at export time, including in-progress survey/review/funding stages; it is not a final delivery outcome or an Excel checkbox. For intakeType=other (proposal/custom), screening is stage-one review by Call Center or an eligible approver/chair/survey_approver and review2 is Approver decision with required amount, without a survey. completedAt is the stored handover completion date. Frontend workbook labels current stage and aid outcome separately. Other operational roles are forbidden, including Monitoring. Records an export audit event and returns Cache-Control: no-store, private. Limited to 5 requests per minute.',
    responses: {
      200: { description: 'Private report rows for XLSX generation, without pagination.' },
      401: { description: 'Authentication required' },
      403: { description: 'Requires module admin, Superadmin or Call Center role' },
      422: { description: 'Invalid application filters' },
      429: { description: 'Export rate limit exceeded' },
    },
  },
};

const error = { description: 'Request rejected', content: json({ $ref: '#/components/schemas/Error' }) };
for (const path of ['/api/v1/academy/teacher/materials', '/api/v1/academy/teacher/materials/{id}']) {
  document.paths[path] = { post: {
    summary: 'Save teacher material with optional audio upload',
    description: 'Academy teacher/admin only. Audio and publication saved atomically. New materials append automatically within the chapter; edits preserve order. Teacher materials use releaseDay 1 (available once the course has started). Manual order/releaseDay inputs are ignored. Omitted audio preserves existing source. Maximum 50 MB. Supports MP3, WAV, OGG, M4A and browser WebM recordings.',
    ...(path.endsWith('{id}') ? { parameters: [{ name: 'id', in: 'path', required: true, schema: { type: 'string' } }] } : {}),
    requestBody: { required: true, content: { 'multipart/form-data': { schema: { type: 'object', required: ['chapterId', 'title'], properties: {
      chapterId: { type: 'string' }, title: { type: 'string', maxLength: 191 }, order: { type: 'integer', minimum: 0 },
      releaseDay: { type: 'integer', minimum: 1, maximum: 30 }, contentSummary: { type: 'string', maxLength: 30000 },
      isPublished: { type: 'boolean' }, file: { type: 'string', format: 'binary' }
    } } } } },
    responses: { 200: { description: 'Material saved' }, 401: error, 403: error, 404: error, 422: error }
  } };
}
document.paths['/api/v1/academy/teacher/materials'].get = {
  summary: 'List teacher materials with cohort filter and server pagination',
  description: 'Teacher/admin only. view=table returns items, chapters (selector metadata only), cohorts, page, lastPage, total and perPage=10. Without view=table the legacy chapter response is preserved. Stable ascending creation time and ID ordering. Excess pages clamp to the last page.',
  parameters: [
    { name: 'view', in: 'query', schema: { type: 'string', enum: ['table'] } },
    { name: 'cohort', in: 'query', schema: { type: 'string', maxLength: 191 } },
    { name: 'page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 100000 } }
  ],
  responses: { 200: { description: 'Material list', content: json({ type: 'object', properties: { data: {
    type: 'object', properties: {
      items: { type: 'array', items: { type: 'object', properties: {
        id: { type: 'string' }, title: { type: 'string' }, chapterId: { type: 'string' }, chapterTitle: { type: 'string' },
        cohortTitle: { type: 'string' }, contentSummary: { type: ['string', 'null'] }, videoUrl: { type: 'string' }, isPublished: { type: 'boolean' }
      } } }, chapters: { type: 'array', items: { type: 'object' } }, cohorts: { type: 'array', items: { type: 'object' } },
      page: { type: 'integer' }, lastPage: { type: 'integer' }, total: { type: 'integer' }, perPage: { const: 10 }
    }
  } } }) }, 401: error, 403: error, 422: error }
};
document.paths['/api/v1/academy/teacher/quizzes'] = { get: {
  summary: 'List teacher exams with cohort filtering and pagination',
  description: 'Teacher/admin only. view=table returns items (exam identity, cohort/chapter, type, start/close timestamps, duration, question count and status), chapters selector metadata, cohorts, page, lastPage, total, perPage=10. Legacy chapter response remains without view=table.',
  parameters: [
    { name: 'view', in: 'query', schema: { type: 'string', enum: ['table'] } },
    { name: 'cohort', in: 'query', schema: { type: 'string', maxLength: 191 } },
    { name: 'page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 100000 } }
  ],
  responses: { 200: { description: 'Paginated exam list' }, 401: error, 403: error, 422: error }
} };
document.paths['/api/v1/academy/teacher/quizzes/{id}'] = { get: {
  summary: 'Read teacher exam editor and paginated questions',
  description: 'Teacher/admin only: question options and keys are private. view=table limits quiz.questions to 10/page and adds cohortTitle and pagination (page,lastPage,total,perPage). Other quiz fields and scope are unchanged. Legacy request returns all questions.',
  parameters: [
    { name: 'id', in: 'path', required: true, schema: { type: 'string' } },
    { name: 'view', in: 'query', schema: { type: 'string', enum: ['table'] } },
    { name: 'page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 100000 } }
  ],
  responses: { 200: { description: 'Exam editor with question options and teacher-only keys' }, 401: error, 403: error, 404: error, 422: error }
} };
document.paths['/api/v1/academy/questions/{id}/media'] = { get: {
  summary: 'Stream private image or audio attached to an Academy question',
  description: 'Academy authentication is required. Teacher/admin roles may read question media; participants must be enrolled and authorized for the related quiz. Files are stored outside the public web root and responses disable caching and MIME sniffing.',
  parameters: [{ name: 'id', in: 'path', required: true, schema: { type: 'string' } }],
  responses: {
    200: { description: 'Question media', headers: { 'Cache-Control': { schema: { type: 'string', pattern: '(^|,\\s*)no-store(,|$)' } }, 'X-Content-Type-Options': { schema: { const: 'nosniff' } } }, content: {
      'image/jpeg': { schema: { type: 'string', format: 'binary' } },
      'image/png': { schema: { type: 'string', format: 'binary' } },
      'image/webp': { schema: { type: 'string', format: 'binary' } },
      'audio/mpeg': { schema: { type: 'string', format: 'binary' } },
      'audio/wav': { schema: { type: 'string', format: 'binary' } },
      'audio/ogg': { schema: { type: 'string', format: 'binary' } },
      'audio/mp4': { schema: { type: 'string', format: 'binary' } },
      'audio/webm': { schema: { type: 'string', format: 'binary' } },
    } },
    401: error, 403: error, 404: error,
  },
} };
for (const path of ['/api/v1/academy/teacher/quizzes', '/api/v1/academy/teacher/quizzes/{id}']) {
  document.paths[path].post = {
    summary: 'Save teacher exam with daily chapter or weekly/final cohort curriculum',
    description: 'Teacher/admin only. DAILY requires chapterId. WEEKLY/FINAL creation accepts courseId from the selected cohort curriculum without chapterId; existing clients may still send chapterId. Edits preserve existing curriculum relationship. Mismatched chapter/course rejected 422. Existing quiz validation and publication requirements apply.',
    ...(path.endsWith('{id}') ? { parameters: [{ name: 'id', in: 'path', required: true, schema: { type: 'string' } }] } : {}),
    requestBody: { required: true, content: json({ type: 'object', required: ['title', 'timeLimitMinutes'], properties: {
      kind: { type: 'string', enum: ['DAILY', 'WEEKLY', 'FINAL'] }, courseId: { type: 'string' }, chapterId: { type: 'string' },
      title: { type: 'string' }, timeLimitMinutes: { type: 'integer', minimum: 1, maximum: 1440 }
    } }) },
    responses: { 200: { description: 'Exam saved' }, 401: error, 403: error, 404: error, 422: error }
  };
}
document.paths['/api/v1/academy/materials'] = { get: {
  summary: 'List published materials within the viewer cohort access',
  description: 'sort=latest orders by creation time descending then ID; default keeps curriculum ordering. Existing publication, membership and module checks remain. Returns items, total, page, pages.',
  parameters: [{ name: 'sort', in: 'query', schema: { type: 'string', enum: ['latest'] } },
    { name: 'page', in: 'query', schema: { type: 'integer', minimum: 1 } },
    { name: 'cohort', in: 'query', schema: { type: 'string' } }],
  responses: { 200: { description: 'Accessible material metadata' }, 401: error, 403: error }
} };
for (const path of ['/api/v1/academy/teacher/questions', '/api/v1/academy/teacher/questions/{id}']) {
 document.paths[path] = { get: {
  summary: path.endsWith('{id}') ? 'Read private teacher discussion detail' : 'List teacher discussions with pagination',
  description: 'Teacher/admin only. Detail includes question, answer, dates, participant name and cohort/program metadata. List view=table returns items,page,pages,total at 10 per page, unanswered first. Legacy list response remains without view=table.',
  parameters: path.endsWith('{id}') ? [{ name: 'id', in: 'path', required: true, schema: { type: 'string' } }] : [
   { name: 'view', in: 'query', schema: { type: 'string', enum: ['table'] } },
   { name: 'page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 100000 } }
  ],
  responses: { 200: { description: 'Private discussion data' }, 401: error, 403: error, 404: error, 422: error }
 } };
}
for (const path of ['/api/v1/academy/learning/discussions', '/api/v1/academy/learning/discussions/{id}']) {
 document.paths[path] = { get: {
  summary: path.endsWith('{id}') ? 'Read own participant discussion' : 'List own participant discussions',
  description: 'Active participant profile required. Only own discussions in enrolled published courses are returned; foreign detail IDs return 404. view=table returns questions as items,page,pages,total at 10 per page alongside existing enrollments/session metadata. Legacy list response preserved otherwise.',
  parameters: path.endsWith('{id}') ? [{ name: 'id', in: 'path', required: true, schema: { type: 'string' } }] : [
   { name: 'view', in: 'query', schema: { type: 'string', enum: ['table'] } },
   { name: 'page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 100000 } }
  ],
  responses: { 200: { description: 'Own discussion data' }, 401: error, 403: error, 404: error, 422: error }
 } };
}
document.paths['/api/v1/academy/teacher/sessions'] = { get: {
 summary: 'List live Q&A sessions and cohort curriculum choices for teachers',
 description: 'Teacher/admin only. Returns courses selector metadata and sessions (items,page,pages,total), 10/page, latest start first. Meeting links remain private to managers and enrolled participants through the existing participant discussions endpoint.',
 parameters: [{ name: 'page', in: 'query', schema: { type: 'integer', minimum: 1, maximum: 100000 } }],
 responses: { 200: { description: 'Session management data' }, 401: error, 403: error, 422: error }
} };
document.paths['/api/v1/academy/courses/{courseId}/sessions'] = { post: {
 summary: 'Create a live Q&A meeting schedule',
 description: 'Teacher/admin only. startsAt is explicit WIB (UTC+7), stored in UTC, and must be in the future. Meeting URL is supplied by the teacher; no room is created by this endpoint.',
 parameters: [{ name: 'courseId', in: 'path', required: true, schema: { type: 'string' } }],
 requestBody: { required: true, content: json({ type: 'object', required: ['title', 'startsAt', 'joinUrl'], properties: {
 title: { type: 'string', maxLength: 191 }, startsAt: { type: 'string', pattern: '^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}$' }, joinUrl: { type: 'string', maxLength: 2048 }
 } }) },
 responses: { 200: { description: 'Session saved' }, 401: error, 403: error, 404: error, 422: error }
} };
document.paths['/api/v1/academy/admin/cohorts/{id}/chapters'] = {
  post: { summary: 'Prepare at least 12 chapters and a 30-day cohort curriculum',
    description: 'Academy admin only. Idempotent; preserves existing chapters, lessons and progress. New cohorts are prepared automatically.',
    parameters: [{ name: 'id', in: 'path', required: true, schema: { type: 'string' } }],
    responses: { 200: { description: 'Chapters prepared', content: json({ type: 'object', properties: { data: { type: 'object', properties: { courseId: { type: 'string' }, error: { type: 'string' }, message: { type: 'string' } } } } }) }, 401: error, 403: error, 404: error }
  }
};
document.components.schemas.AcademyParticipantImport = {
  type: 'object', required: ['cohortId', 'gender', 'rows'],
  properties: {
    cohortId: { type: 'string', description: 'Existing Academy cohort ID; no program or open registration required.' },
    gender: { type: 'string', enum: ['IKHWAN', 'AKHWAT'], description: 'One group for every participant in the workbook.' },
    rows: { type: 'array', minItems: 1, maxItems: 200, items: {
      type: 'object', additionalProperties: false, required: ['rowNumber', 'name', 'phone', 'address'],
      properties: {
        rowNumber: { type: 'integer', minimum: 2, maximum: 10001 },
        name: { type: 'string', minLength: 2, maxLength: 100 },
        phone: { type: 'string', description: 'Indonesian mobile number; 08, 8, 628 and +628 prefixes accepted. Spaces, parentheses, dots and hyphens removed; stored as 628 followed by 7–12 digits. Duplicate normalized numbers within one batch rejected.' },
        address: { type: 'string', minLength: 1, maxLength: 2000 },
      },
    } },
  },
};
document.components.schemas.AcademyParticipantImportResult = {
  type: 'object', additionalProperties: false, required: ['createdCount', 'skippedCount', 'credentials'],
  properties: {
    createdCount: { type: 'integer', minimum: 0, maximum: 200 },
    skippedCount: { type: 'integer', minimum: 0, maximum: 200 },
    credentials: { type: 'array', maxItems: 200, items: {
      type: 'object', additionalProperties: false, required: ['name', 'phone', 'code', 'password'],
      properties: { name: { type: 'string' }, phone: { type: 'string' }, code: { type: 'string' }, password: { type: 'string', description: 'Default initial password 12345678 for newly imported participants. Must be changed on first login; persisted only as a password hash. Existing accounts are never reset by re-importing.' } },
    } },
  },
};
document.paths['/api/v1/academy/admin/participant-imports'] = { post: {
  tags: ['Academy'], summary: 'Import participant registrations from parsed Excel rows', security: [{ bearerAuth: [] }],
  description: 'Explicit bulk-registration action returning 200. Active Academy admin/superadmin only. The browser reads one .xlsx worksheet (up to 5 MiB) with Nama, No HP, Alamat headers; only parsed rows are sent to Laravel. Atomic transaction: any invalid/conflicting row rolls back the batch. Exact existing active participants (same normalized phone, case-insensitive name, trimmed address, cohort membership and group) are skipped; passwords and memberships remain unchanged. Other matches are rejected with row-specific 422 details; old accounts are never moved to another cohort. New accounts receive PAZ login codes, mandatory password change and cohort/program enrollment. Response has Cache-Control: no-store, private; no stored import file or plaintext-password history. Re-imports never return old passwords.',
  requestBody: { required: true, content: json({ $ref: '#/components/schemas/AcademyParticipantImport' }) },
  responses: {
    200: { description: 'Atomic import result; download credentials before leaving the page.', headers: { 'Cache-Control': { schema: { type: 'string', const: 'no-store, private' } } }, content: json({ type: 'object', required: ['data'], properties: { data: { $ref: '#/components/schemas/AcademyParticipantImportResult' } } }) },
    401: error, 403: error, 404: error, 422: error,
  },
} };
document.paths['/api/v1/sarsip/profile'] = {
  get: {
    summary: 'Read public SARSIP profile and hero image', security: [],
    responses: {
      200: { description: 'Public profile', content: json({
        type: 'object', required: ['data'], additionalProperties: false,
        properties: { data: { $ref: '#/components/schemas/SarsipProfile' } },
      }) },
      403: error,
    },
  },
  put: {
    summary: 'Save SARSIP profile and optional hero image',
    description: 'Requires an active user with SARSIP access. Older clients may omit heroImage to keep the current photo; send null to return to the built-in illustration.',
    requestBody: { required: true, content: json({ $ref: '#/components/schemas/SarsipProfileUpdate' }) },
    responses: {
      200: { description: 'Saved', content: json({ type: 'object', required: ['ok'], properties: { ok: { const: true } } }) },
      401: error, 403: error, 422: error,
    },
  },
};
document.components.schemas.BantuanMobileLogin = {
  type: 'object', required: ['code', 'password'],
  properties: {
    code: { type: 'string', minLength: 3, maxLength: 32, pattern: '^[a-zA-Z0-9][a-zA-Z0-9_-]{2,31}$', description: 'Existing ERP account code; outer whitespace is trimmed and lookup is case-insensitive.' },
    password: { type: 'string', minLength: 1, maxLength: 72, writeOnly: true },
  },
};
document.components.schemas.BantuanMobileToken = {
  type: 'object', required: ['data'], additionalProperties: false,
  properties: { data: {
    type: 'object', required: ['token', 'expires_at'], additionalProperties: false,
    properties: { token: { type: 'string', minLength: 1 }, expires_at: { type: 'string', format: 'date-time' } },
  } },
};
document.paths['/api/v1/bantuan/mobile/login'] = { post: {
  summary: 'Log in to Bantuan mobile using an existing ERP account', security: [],
  description: 'Core credentials and live Bantuan module access are checked before issuing a bantuan-mobile Sanctum token. Expiration follows Core TokenIssuer. No session cookie is created or changed. Use the token as Bearer authorization on the existing Bantuan notifications endpoint. Uses the shared throttle:login limiter (5 attempts per minute per normalized account code and IP).',
  requestBody: { required: true, content: json({ $ref: '#/components/schemas/BantuanMobileLogin' }) },
  responses: {
    200: { description: 'Mobile token issued', headers: { 'Cache-Control': { required: true, schema: { type: 'string', pattern: '(^|,\\s*)no-store(,|$)' } } }, content: json({ $ref: '#/components/schemas/BantuanMobileToken' }) },
    401: error, 403: error, 422: error,
    429: { ...error, headers: { 'Retry-After': { required: true, schema: { type: 'string' } } } },
  },
} };

// Bantuan mobile push registration and session lifecycle.
const mobileNoContent = { description: 'Completed; empty response body' };
document.paths['/api/v1/bantuan/mobile/devices'] = {
  post: {
    summary: 'Register or rotate the current mobile sessions FCM device',
    description: 'Requires bantuan-mobile Sanctum token, active user and live Bantuan access. Device token is encrypted at rest. Upsert is idempotent; no token is returned.',
    requestBody: { required: true, content: json({ type: 'object', required: ['token'], properties: { token: { type: 'string', minLength: 1, maxLength: 4096, writeOnly: true } } }) },
    responses: { 204: mobileNoContent, 401: error, 403: error, 422: error, 429: error },
  },
  delete: { summary: 'Unregister devices belonging to the current mobile session', responses: { 204: mobileNoContent, 401: error, 403: error, 429: error } },
};
document.paths['/api/v1/bantuan/mobile/session'] = {
  delete: { summary: 'Revoke the current mobile session and remove its devices', description: 'Requires a bantuan-mobile Sanctum token. Logout remains available after module access is revoked.', responses: { 204: mobileNoContent, 401: error, 403: error } },
};


document.paths['/api/v1/bantuan/santunan/periods'] = {post:{tags:['Bantuan'],summary:'Buat santunan rutin bulan berikutnya',description:'Admin/bendahara saja. Seluruh rutin bulan sumber disalin secara atomik; tidak rutin, laporan dan foto tidak disalin. Tujuan yang sudah memiliki rutin ditolak.',security:[{bearerAuth:[]}],requestBody:{required:true,content:{'application/json':{schema:{type:'object',required:['sourcePeriod'],properties:{sourcePeriod:{type:'string',pattern:'^[0-9]{4}-(0[1-9]|1[0-2])$'}}}}}},responses:{'201':{description:'Periode dibuat',headers:{Location:{schema:{type:'string'}}},content:{'application/json':{schema:{type:'object',required:['data'],properties:{data:{type:'object',required:['period','createdCount'],properties:{period:{type:'string'},createdCount:{type:'integer',minimum:1}}}}}}}},'403':{description:'Peran tidak diizinkan'},'409':{description:'Rutin bulan tujuan sudah ada'},'422':{description:'Input invalid, sumber kosong, atau penyalur tidak aktif'}}}};
// Cookie-authenticated PWA registrations remain separate from native mobile sessions.
const pwaContext = {type:'object',required:['enabled','registered','userId','binding','firebase','vapidKey'],additionalProperties:false,properties:{
  enabled:{type:'boolean'},registered:{type:'boolean'},userId:{type:'string'},binding:{type:'string',pattern:'^[a-f0-9]{64}$'},
  firebase:{anyOf:[{type:'null'},{type:'object',required:['apiKey','projectId','messagingSenderId','appId'],additionalProperties:false,properties:{apiKey:{type:'string'},projectId:{type:'string'},messagingSenderId:{type:'string'},appId:{type:'string'}}}]},
  vapidKey:{type:['string','null']},
}};
document.paths['/api/v1/bantuan/pwa/push-context']={get:{summary:'Read public Firebase Web config and current PWA session binding',description:'Requires next-server session, active user and Bantuan access. No Sanctum token, service-account key or server file path is returned. Cookie callers use the normal Core session.',responses:{200:{description:'Private context; no-store',headers:{'Cache-Control':{schema:{type:'string'}}},content:json({type:'object',required:['data'],properties:{data:pwaContext}})},401:error,403:error,429:error}}};
document.paths['/api/v1/bantuan/pwa/devices']={
  post:{summary:'Register or rotate the current web sessions PWA FCM device',description:'Requires active next-server session, Bantuan access and configured Firebase Web/VAPID. Token encrypted at rest; one registration per web session. Repeat preserves registration start date; a shared browser token changes owner atomically.',requestBody:{required:true,content:json({type:'object',required:['token'],properties:{token:{type:'string',minLength:1,maxLength:4096,writeOnly:true}}})},responses:{204:mobileNoContent,401:error,403:error,422:error,429:error,503:error}},
  delete:{summary:'Unregister the current web sessions PWA device',description:'Remains available after Bantuan access is revoked. Other sessions and native registrations remain untouched.',responses:{204:mobileNoContent,401:error,403:error,429:error}},
};
// Private santunan evidence: only the two original photos are mandatory.
document.paths['/api/v1/bantuan/santunan/{id}/documents'] = {post:{
  tags:['Bantuan'], summary:'Upload private santunan evidence',
  description:'Assigned volunteer or module admin; only after transfer and before completion. transfer_receipt is optional and never replaces aid_paper or recipient_photo. One file per kind; encrypted storage.',
  security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string',format:'uuid'}}],
  requestBody:{required:true,content:{'multipart/form-data':{schema:{type:'object',required:['kind','file'],properties:{kind:{type:'string',enum:['aid_paper','recipient_photo','transfer_receipt']},file:{type:'string',format:'binary',description:'Any file format; maximum 10240 KiB per file. Non-previewable formats are served as authenticated downloads with attachment disposition, nosniff and sandbox CSP.'}}}}}},
  responses:{201:{description:'Evidence uploaded',content:json({type:'object',required:['data'],properties:{data:{type:'object',required:['id','kind'],properties:{id:{type:'string',format:'uuid'},kind:{type:'string',enum:['aid_paper','recipient_photo','transfer_receipt']}}}}})},401:error,403:error,404:error,409:error,422:error,503:error},
}};
document.paths['/api/v1/bantuan/applications/{id}/actions/survey_submit'] = {post:{tags:['Bantuan'],summary:'Submit an assigned survey',description:'Requires the assigned verifier (or module admin). Completeness and evidence checks remain mandatory. All survey submissions enter survey_cc_review. Call Center officers may review their own assigned surveys and explicitly forward them with survey_review_submit to survey_submitted for independent Approver review. Self approval remains forbidden.',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version','survey'],properties:{version:{type:'integer',minimum:1},survey:{type:'object',additionalProperties:true},applicant:{type:'object',additionalProperties:true}}})},responses:{200:{description:'Survey recorded with current application status and version'},403:error,404:error,409:error,422:error}}};
for (const module of ['tanwir','ojol']) {
 const rowProperties={id:{type:'string'},code:{type:'string'},name:{type:'string'},active:{type:'integer'},group_name:{type:['string','null']},group_id:{type:['string','null']},last_submission:{type:['string','null']}};
 for(const field of ['assigned','due','submitted','approved','pending','rejected','on_time','late','attempts','quizzes','missing','overdue','due_submitted']) rowProperties[field]={type:'integer',minimum:0};
 rowProperties.score={type:['number','null']};rowProperties.completion={type:['number','null']};
 document.paths[`/api/v1/${module}/reports/participants`]={get:{summary:'Participant activity and quiz performance report',description:'Admin/superadmin see their module. Guru Tanwir sees current PIC groups and relevant tasks; Ojol guru sees only tasks they own or co-review. Participants denied. Denominator uses current group and task creation dates in WIB; results are current, not historical enrollment snapshots. Missing = assigned minus submitted; overdue = expired minus submitted expired tasks. Consistent = at least 80% assigned tasks submitted on time. Score is average quiz score; summary is weighted by quiz count. Private no-store. Pagination applies to participants; export follows all pages.',security:[{bearerAuth:[]}],parameters:[...['from','to','q','group','teacher','type','active','engagement','min_score','sort','page','per_page'].map(name=>({name,in:'query',schema: name==='page'||name==='per_page'?{type:'integer',minimum:1,...(name==='per_page'?{maximum:100}:{})}:name==='min_score'?{type:'number',minimum:0,maximum:100}:{type:'string',...(name==='type'?{enum:['voice_note','video','quiz']}:name==='active'?{enum:['1','0']}:name==='engagement'?{enum:['consistent','attention','none']}:name==='sort'?{enum:['name','-completion','-score','-missing']}:name==='from'||name==='to'?{format:'date'}:{})}}))],responses:{200:{description:'Paginated participant metrics with filtered summary and authorized filter options',content:json({type:'object',required:['data','meta','links','summary','groups','teachers','scope'],properties:{data:{type:'array',items:{type:'object',properties:rowProperties}},meta:{type:'object',properties:{current_page:{type:'integer'},last_page:{type:'integer'},total:{type:'integer'},per_page:{type:'integer'}}},links:{type:'object'},summary:{type:'object',properties:Object.fromEntries(['participants','assigned','approved','pending','overdue','late','score'].map(k=>[k,{type:k==='score'?['number','null']:'integer'}]))},groups:{type:'array',items:{type:'object'}},teachers:{type:'array',items:{type:'object'}},scope:{type:'string',enum:['admin','guru']}}})},401:error,403:error,422:error}}};
}
document['x-bantuan-application-visibility'] = {
  restrictedRoles: ['requester', 'verifier', 'volunteer'],
  observer: { label: 'Pengurus', scope: 'All applications and private details, documents, timeline and funding groups', allowedApplicationMutations: ['comment'], combinedRoles: 'Other explicitly granted roles retain their own mutation permissions' },
  allApplicationsRoles: ['admin', 'call_center', 'approver', 'chair', 'fund_requester', 'treasurer', 'observer', 'survey_approver'],
  surveyApprover: { role: 'survey_approver', label: 'Penyetuju Survei', allowedApplicationMutations: ['review1_approve', 'review1_reject', 'request_data (review1 only)', 'comment'], forbids: ['amount decisions', 'survey result approval', 'bypass approval', 'self approval beyond stage one (or own survey)'], resolution: 'First valid versioned decision wins; existing Approver and Chair retain first stage access' },
  rule: 'Union of granted roles. Restricted-only accounts see applications they created or are assigned to as verifier/distributor. Any all-applications role sees all applications, including rows without an amount. The ongoing view intersects this scope with active statuses. Mutation permissions and private-document access remain separately authorized.',
};
// Compact location metadata for the authorized Bantuan listing; never full street/NIK/phone.
document.components.schemas.BantuanApplicationSummary = {
  type: 'object', additionalProperties: true,
  properties: { surveySubmittedAt: { type: ['string', 'null'], format: 'date-time', description: 'Latest recorded survey_submit event timestamp while awaiting Call Center survey review (survey_cc_review); null for other stages or missing history. Not application creation, survey visit date or last edit time.' }, shortLocation: { type: 'string', maxLength: 100, description: 'District and city without administrative prefixes. Falls back to locality segments from applicant.street, then region. House numbers and the street line are excluded. Empty when unavailable.' } },
};

document['x-bantuan-previous-aid'] = {field:'applicant.previousAidNotes',type:'string',maxLength:5000,requiredWhen:'applicant.previousAid is true on final intake or survey validation',description:'Describe when, assistance type and amount, and provider. Drafts allow incomplete notes; false permits empty notes.'};

document['x-bantuan-new-submission-notifications'] = {event:'submit',fromStatus:'draft',additionalRecipients:['call_center'],description:'Notify Call Center on first submission, preserving next-stage approver recipients and actor exclusion. Draft saves do not notify. Multi-role recipients receive a single notification.'};

document['x-bantuan-income'] = {field:'applicant.income',oneOf:[{type:'string',minLength:1,maxLength:1000},{type:'integer',minimum:0,maximum:9000000000000}],description:'Required on final intake. Accepts free text, income ranges or irregular-income descriptions; legacy integer values remain supported. incomePeriod remains hari/pekan/bulan. Text is preserved in survey, approver details, profiles and reports without conversion to a single amount.'};

document['x-bantuan-application-notes'] = { field: 'applicant.applicationNotes', type: 'string', nullable: true, maxLength: 10000, required: false, description: 'Optional per-application message from the applicant, supported for every intake source and drafts. Included in authorized application details; separate from survey notes and internal comments.' };

document.paths['/api/v1/bantuan/applications/{id}/actions/survey_review_withdraw'] = {post:{tags:['Bantuan'],summary:'Withdraw survey results for Call Center review',description:'Call Center or module admin only. Allowed from survey_submitted or review2 before an Approver decision. Preserves applicant, survey and documents; transitions to survey_cc_review. Repeated review and submission are supported. Version locking prevents withdrawing after a concurrent decision.',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version'],properties:{version:{type:'integer',minimum:1}}})},responses:{200:{description:'Current application with incremented version'},403:error,404:error,409:error,422:error}}};

document['x-bantuan-permanent-deletion'] = { authorizedRoles: ['superadmin','admin','call_center'], description: 'May permanently delete applications at any stage, including applications created by another officer. Non-draft deletion requires exact application number confirmation; version locking remains mandatory. Other operational roles retain owned-draft deletion only.' };

document.paths['/api/v1/bantuan/applications/{id}/manual-processes'] = {post:{tags:['Bantuan'],summary:'Record an externally performed workflow step',description:'Call Center, module admin or Superadmin only. Executes the existing stage transition and completeness/evidence/version checks without impersonating the field officer. No arbitrary status writes. manual identifies the real performer (active matching account or external name), channel, actual date and source note; recorder identity comes from authentication. Survey and handover performer must match assignment. Funding groups remain protected. External verifier becomes distributor automatically after amount approval. Phones and source notes are encrypted and shown only in authorized detail/history. Other roles cannot use this endpoint or bypass checks through the regular action endpoint.',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['action','version','manual'],properties:{action:{type:'string'},version:{type:'integer',minimum:1},manual:{type:'object',required:['channel','date','note'],properties:{actorId:{type:'string',nullable:true},name:{type:'string',maxLength:191,description:'Required without actorId'},phone:{type:'string',maxLength:30,nullable:true},channel:{enum:['whatsapp','telegram','other']},date:{type:'string',format:'date'},note:{type:'string',minLength:5,maxLength:5000}}},survey:{type:'object'},applicant:{type:'object'},handover:{type:'object'},surveyAddress:{type:'string'},amount:{type:'integer'},transferDate:{type:'string',format:'date'},transferAmount:{type:'integer'},account:{type:'string'},reason:{type:'string'},reference:{type:'string'}}})},responses:{200:{description:'Authorized application detail with persisted manual attribution'},403:error,404:error,409:error,422:error}}};

document['x-bantuan-application-search'] = {parameter:'search',maxLength:191,matching:'Case-insensitive literal tokens; all tokens may match different supported fields. Pagination, menu filters, task assignment and row visibility remain in force.',fields:['name','number','program','region','status','source','amount','created date','creator name/code','verifier name/code','distributor name/code','manual field officer names'],privateFields:'Address, survey address, phone, job, problem and application notes only for rows the current officer can read sensitively. NIK only exact 16 digits. Encrypted private fields are streamed in the scoped server query, never stored as plaintext indexes or returned by search.'};

document.paths['/api/v1/bantuan/funding-requests/{id}/manual-decision']={post:{tags:['Bantuan'],summary:'Record external decision for a complete funding group',description:'Call Center or module admin/Superadmin. Same decision, reason, group version and complete item versions as the normal decision endpoint plus manual attribution (actorId or name, channel, date, note). The entire group is updated atomically, existing state/version/amount checks apply, and every application audit preserves the real performer and authenticated recorder.',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version','decision','items','manual'],properties:{version:{type:'integer'},decision:{enum:['approved','rejected']},reason:{type:'string',nullable:true},manual:{type:'object'},items:{type:'array',minItems:1,maxItems:100,items:{type:'object',required:['id','version'],properties:{id:{type:'string'},version:{type:'integer'}}}}}})},responses:{200:{description:'Funding group with synchronized application decisions'},403:error,404:error,409:error,422:error}}};

document['x-lazsip-contact-validation'] = {
  endpoint: '/api/v1/lazsip/site-content/kontak', method: 'PUT',
  requiredContentFields: { address: 'string, 10-2000 characters', phone: 'string, 8-50 characters; optional leading +, digits, spaces, parentheses, dots and hyphens', email: 'RFC-valid email, max 191 characters' },
  optionalSocialFields: ['instagram', 'facebook', 'youtube'],
  invalidResponse: 422, description: 'Invalid updates preserve the previously saved public contact details.',
};


// Photo pins stay on the same private, authorized document representation.
const photoLocation = {type:['object','null'],additionalProperties:false,required:['latitude','longitude','source'],properties:{
 latitude:{type:'number',minimum:-90,maximum:90},longitude:{type:'number',minimum:-180,maximum:180},source:{type:'string',enum:['exif','device']},accuracy:{type:['number','null'],minimum:0,maximum:10000000}
},description:'Uploader-provided coordinates, not verified proof. exif = GPS from original metadata; device = device position at upload, not capture. Encrypted at rest. Legacy photos have null location.'};
document.components.schemas.BantuanPhotoLocation=photoLocation;
const photoLocationInput={...photoLocation,type:'object'};
const photoUploadPath='/api/v1/bantuan/applications/{id}/documents';
document.paths[photoUploadPath]={post:{tags:['Bantuan'],summary:'Upload private application photo with optional location',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string',format:'uuid'}}],description:'Existing stage, role and sensitive-document permissions apply. Call Center may attach intake documents (face, ktp, kk, supporting, including PDF) in draft, needs_data, screening, review1, survey_assignment, survey_assigned, survey_cc_review, bypass_review and rejected_t1 during intake corrections. Other roles and operational evidence retain existing restrictions; used evidence cannot be removed. handover_supporting is optional, repeatable handover evidence during disbursed status; it never replaces mandatory handover/certificate documents. Use multipart fields location[latitude], location[longitude], location[source] and optionally location[accuracy]. No location is inferred for old photos. clientId replay preserves the first upload and its location.',requestBody:{required:true,content:{'multipart/form-data':{schema:{type:'object',required:['kind','file'],properties:{kind:{type:'string',enum:['face','ktp','kk','supporting','sktm','survey_recipient','survey_front','survey_inside','survey_environment','survey_other','transfer','handover','certificate','receipt','education_other','handover_supporting','return']},file:{type:'string',format:'binary',description:'Any file format; maximum 10240 KiB per file. Non-previewable formats are served as authenticated downloads with attachment disposition, nosniff and sandbox CSP.'},clientId:{type:'string',format:'uuid'},caption:{type:'string',maxLength:1000},location:photoLocationInput}}}}},responses:{200:{description:'Existing upload replayed'},201:{description:'Photo created; data contains id and kind'},401:error,403:error,404:error,409:error,422:error,503:error}}};
document.paths['/api/v1/bantuan/santunan/{id}/documents'].post.requestBody.content['multipart/form-data'].schema.properties.location=photoLocationInput;
document.components.schemas.BantuanPhotoDocument={type:'object',required:['id','kind','location'],properties:{id:{type:'string'},kind:{type:'string'},location:{$ref:'#/components/schemas/BantuanPhotoLocation'}},additionalProperties:true};
const photoDocuments={type:'array',items:{$ref:'#/components/schemas/BantuanPhotoDocument'}};
document.paths['/api/v1/bantuan/applications/{id}']={get:{tags:['Bantuan'],summary:'Read authorized application details and private photo pins',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string',format:'uuid'}}],description:'Preserves existing record scope and sensitive-document filtering. Private no-store. Location is returned only for visible documents.',responses:{200:{description:'Application detail',content:json({type:'object',required:['data'],properties:{data:{type:'object',required:['documents'],properties:{documents:photoDocuments},additionalProperties:true}}})},401:error,403:error,404:error}}};
document.paths['/api/v1/bantuan/santunan'].get={tags:['Bantuan'],summary:'Read authorized santunan and photo pins',security:[{bearerAuth:[]}],description:'Existing role scope and filters apply. Volunteers only see assigned records. Private no-store.',responses:{200:{description:'Authorized santunan records',content:json({type:'object',required:['data'],properties:{data:{type:'array',items:{type:'object',required:['documents'],properties:{documents:photoDocuments},additionalProperties:true}}}})},401:error,403:error,422:error}};
document['x-bantuan-photo-locations']={applicationDetail:'Authorized GET /api/v1/bantuan/applications/{id}: documents[].location',santunanList:'Authorized GET /api/v1/bantuan/santunan: data[].documents[].location',schema:{$ref:'#/components/schemas/BantuanPhotoLocation'},visibility:'Same document filtering and record ownership as private photos. No public location endpoint. Browser builds a map link only after authorization. Opening it shares coordinates with the map provider.'};

document.components.schemas.BantuanTelephone = {type:'string',minLength:8,maxLength:30,pattern:'^\\+?[0-9 ()-]+$',description:'Optional reporterPhone on application create/update: 8–15 digits, optional leading + (international code cannot start with 0), spaces/hyphens and balanced numeric area-code parentheses. Letters, extensions and invalid digit counts return 422. Enforced on drafts too when present; reporterPhone remains nullable. Formatting is preserved.'};
document.paths['/api/v1/core/module-accounts/{id}/password-reset'] = { post: {
  tags: ['Core'], summary: 'Reset an operational account password without its old password',
  security: [{bearerAuth: []}], parameters: [{name:'id',in:'path',required:true,schema:{type:'string'}}],
  description: 'Active module admins may reset operational accounts only when every target module is managed by that admin. Superadmin may reset operational accounts across modules. Admin identities, superadmin, self and unassigned accounts are excluded. Writes only a password hash, revokes every target token and logs actor/target without credentials. No password is returned. Rate limit 10 requests/minute.',
  requestBody: {required:true,content:json({type:'object',required:['password','password_confirmation'],properties:{password:{type:'string',minLength:12,maxLength:72,writeOnly:true},password_confirmation:{type:'string',minLength:12,maxLength:72,writeOnly:true}}})},
  responses: {200:{description:'Reset completed; Cache-Control: no-store, private',content:json({type:'object',properties:{ok:{const:true},data:{type:'object',properties:{id:{type:'string'},code:{type:'string'}}}}})},401:error,403:error,404:error,422:error,429:error},
} };
document['x-core-operational-password-reset'] = {accountList:'GET /api/v1/core/module-accounts: accounts[].canResetPassword is a UI hint only; authorization is repeated on mutation.',passwordVisibility:'Only the new password entered in the browser can be copied after success. Existing passwords are never retrievable.'};

Object.assign(document.components.schemas.Error.properties.error.properties, {
  diagnosticCode: {type:'string',description:'Stable public diagnostic category such as DB_SCHEMA_MISMATCH, DB_UNAVAILABLE or APP_KEY_MISSING. Does not expose SQL or configuration values.'},
  requestId: {type:'string',format:'uuid',description:'Server-generated support reference, also returned as X-Request-ID and recorded in api_request_failed logs for server failures.'},
  retryAfter: {type:['integer','null'],minimum:0,description:'Seconds until retry when the server supplies Retry-After.'},
});
document['x-api-error-diagnostics']={compatibility:'Existing error.code/message/details remain. Diagnostic metadata is additive. Database duplicates/constraints and busy states return 409; unavailable connections return 503; schema mismatches and unknown database errors return 500.',privacy:'No SQL, bindings, password, exception message, stack or configuration values in public diagnostics. api_request_failed logs include correlation ID, category, route template, exception class and source location, with SQLSTATE/driver code for database failures; request bodies, full URLs, SQL and bindings are not logged by this handler.'};

document['x-ipaymu-request-authentication'] = {method:'POST',serialization:'One JSON string with JSON_UNESCAPED_SLASHES and JSON_UNESCAPED_UNICODE (literal UTF-8); the same bytes are signed and sent as application/json.',stringToSign:'POST:VA:lowercase(SHA256(body)):ApiKey',signature:'HMAC-SHA256 hexadecimal using ApiKey as key',timestamp:'Asia/Jakarta YYYYMMDDHHmmss',credentials:'Trim surrounding whitespace from VA/API key consistently; reject internal whitespace in API key. Snapshot the normalized VA on new transactions.',diagnostics:'payment:ipaymu-check validates configuration; --remote calls /api/v2/balance and discards financial values. Never prints key, VA or signature. Checkout distinguishes IPAYMU_SIGNATURE_REJECTED from IP/domain rejection; definite HTTP 4xx rejections allow retrying the same pending transaction.'};

document.components.schemas.SipDocumentationPhoto = {type:'object',additionalProperties:false,required:['id','image'],properties:{id:{type:'string',format:'uuid'},image:{type:'string',maxLength:191,pattern:'^(?:/uploads/sip/[a-f0-9-]{36}\\.(?:jpg|png|webp)|https?://[^\\s]+)$'},caption:{type:['string','null'],maxLength:500},isDemo:{type:'boolean'}}};
document.components.schemas.LazsipDocumentationPhoto = {type:'object',additionalProperties:false,required:['id','image','caption'],properties:{id:{type:'string',maxLength:64},image:{type:'string',maxLength:191,pattern:'^/(?:uploads/lazsip/[a-f0-9-]{36}\\.(?:jpg|png|webp)|aid/[a-z0-9-]+\\.(?:jpg|png|webp))$'},caption:{type:['string','null'],maxLength:500},isDemo:{type:'boolean'}}};
for (const resource of ['news','beneficiaries']) {
  for (const [path,method] of [[`/api/v1/lazsip/${resource}`,'post'],[`/api/v1/lazsip/${resource}/{id}`,'put']]) {
    document.paths[path] ??= {};
    document.paths[path][method] = {tags:['Lazsip'],summary:`Save LAZSIP ${resource} with optional documentation gallery`,security:[{bearerAuth:[]}],
      description:'Requires active LAZSIP content admin access. Existing resource fields remain required. Optional ordered documentationPhotos has at most 50 photos. Omitted preserves current gallery; [] clears gallery references. IDs must be distinct. Images must use approved LAZSIP upload or aid paths. Draft news is not public. Beneficiary gallery is intentionally public and must not contain private identity or financial documents.',
      parameters:method==='put'?[{name:'id',in:'path',required:true,schema:{type:'string'}}]:[],
      requestBody:{required:true,content:{'application/json':{schema:{type:'object',properties:{documentationPhotos:{type:['array','null'],maxItems:50,items:{$ref:'#/components/schemas/LazsipDocumentationPhoto'}}}}}}},
      responses:{[method==='post'?201:200]:{description:'Content saved'},401:{description:'Unauthenticated'},403:{description:'Forbidden'},422:{description:'Invalid content or gallery'}}};
  }
  document.paths[`/api/v1/lazsip/${resource}/{id}`].get = {tags:['Lazsip'],summary:`Read public LAZSIP ${resource} detail`,parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],description:'Public detail includes optional nullable documentationPhotos containing id, image, caption and isDemo. Draft news returns 404. Beneficiary detail remains explicitly allowlisted without address, NIK or birthDate.',responses:{200:{description:'Public content detail with optional gallery'},404:{description:'Not found'}}};
}
document['x-editorial-news-date'] = {modules:['sip','lazsip'],field:'newsDate',schema:{type:['string','null'],format:'date'},behavior:'Optional editable calendar date YYYY-MM-DD for public news cards/details and chronological ordering after pin priority. Omitted on update preserves value; null uses creation date as fallback. createdAt stays unchanged. Active module content admins only. This is not scheduled publishing; status still controls visibility.'};
for (const path of ['/api/v1/lazsip/news','/api/v1/lazsip/news/{id}']) {
  const method=path.endsWith('{id}')?'put':'post';
  document.paths[path][method].requestBody.content['application/json'].schema.properties.newsDate={type:['string','null'],format:'date'};
}
document['x-sip-content-galleries'] = {resources:['news','program-bantuan','penyaluran-bantuan'],field:'documentationPhotos',schema:{type:'array',maxItems:50,items:{$ref:'#/components/schemas/SipDocumentationPhoto'}},behavior:'Optional ordered public gallery. Omitted on update preserves existing photos; [] clears gallery. IDs must be distinct. Authenticated SIP content editors only can mutate. Draft news galleries remain private.'};
document['x-bantuan-survey-photo-replacement'] = 'DELETE documents permits assigned survey document corrections during survey_assigned and survey_cc_review, including previously used survey evidence. Uploader/Admin ownership and document-role authorization still apply. Files are retained for audit; deleted photos do not count toward requirements. Evidence is locked after forwarding to approval.';
document['x-academy-admin-exam-order'] = 'Admin exam lists use creation time ascending, then ID ascending for ties. Grouped row numbers therefore put newly created exams after older exams, without changing participant deadline ordering.';
document.paths['/api/v1/academy/register'] = {post:{tags:['Academy'],summary:'Self-service account registration is disabled',description:'Always returns 403. Participants contact CS for the external registration form; administrators create accounts per cohort through the existing admin registration or Excel import.',responses:{403:error,429:error}}};
const academyContact = {type:'object',required:['name','phone'],properties:{name:{type:'string',maxLength:100},phone:{type:'string',maxLength:30,description:'Indonesian WhatsApp number; normalized to 62 format and unique in the contact list.'}}};
document.paths['/api/v1/academy/settings/learning'] = {get:{tags:['Academy'],summary:'Academy public contacts and grading weights',responses:{200:{description:'data.csPhone is the primary number; data.csContacts lists named public CS/Admin contacts; data.weights contains DAILY, WEEKLY, FINAL.',content:{'application/json':{schema:{type:'object',properties:{data:{type:'object',properties:{csPhone:{type:'string'},csContacts:{type:'array',items:academyContact},weights:{type:'object',properties:{DAILY:{type:'integer'},WEEKLY:{type:'integer'},FINAL:{type:'integer'}}}}}}}}}},403:error}}};
document.paths['/api/v1/academy/admin/settings/learning'] = {put:{tags:['Academy'],summary:'Update public CS/Admin contacts or global Academy weights',description:'Academy admin only. Contacts and weights may be saved independently. If one weight is supplied all three are required and must sum to 100. Weight changes apply to all cohorts. csPhone remains supported for old clients and updates the first contact without removing additional contacts.',security:[{bearerAuth:[]}],requestBody:{required:true,content:{'application/json':{schema:{type:'object',properties:{csPhone:{type:'string'},csContacts:{type:'array',minItems:1,maxItems:20,items:academyContact},daily_weight:{type:'integer',minimum:0,maximum:100},weekly_weight:{type:'integer',minimum:0,maximum:100},final_weight:{type:'integer',minimum:0,maximum:100}}}},'multipart/form-data':{schema:{type:'object',properties:{csContacts:{type:'array',minItems:1,maxItems:20,items:academyContact},daily_weight:{type:'integer'},weekly_weight:{type:'integer'},final_weight:{type:'integer'}}}}}},responses:{200:{description:'Saved'},401:error,403:error,422:error}}};
const academyMaterialUpload = {
  type:'object', properties:{
    cohortId:{type:'string',description:'Required when creating a material; existing scoped material cannot move cohorts.'},
    title:{type:'string',maxLength:191}, order:{type:'integer',minimum:1},
    isPublished:{type:'boolean'}, shortDescription:{type:['string','null'],maxLength:2000},
    file:{type:'string',format:'binary',description:'Optional replacement audio, maximum 50 MiB. MP3, WAV, OGG or M4A.'},
    removePdfIds:{type:'array',maxItems:100,uniqueItems:true,items:{type:'string',maxLength:100},description:'Edit only: PDF attachment IDs belonging to this material, removed atomically on save. Audio and foreign IDs rejected. Private bytes retained for copies; removed IDs no longer resolve.'},
    pdfFile:{type:'string',format:'binary',description:'Optional PDF attachment, maximum 10 MiB. MIME and file header validated. Appends to existing attachments.'},
  },
};
document.components.schemas.AcademyMaterialUpload = academyMaterialUpload;
for (const [path, method] of [['/api/v1/academy/admin/materials','post'],['/api/v1/academy/admin/materials/{id}','put']]) {
  document.paths[path] ??= {};
  document.paths[path][method] = {
    tags:['Academy'],summary:method==='post'?'Create audio or PDF material':'Update material and optionally upload audio or PDF',
    description:'Academy administrators only. Combined audio and PDF maximum 50 MiB. PDF-only material can be published. Omitted files preserve existing content. Database changes and stored files are rolled back on failure. Private attachments retain enrollment and release checks; no public file URL is created.',
    security:[{bearerAuth:[]}],
    ...(method==='put'?{parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}]}:{}),
    requestBody:{required:true,content:{'multipart/form-data':{schema:method==='post'?{allOf:[{$ref:'#/components/schemas/AcademyMaterialUpload'},{type:'object',required:['cohortId','title']}]}:{$ref:'#/components/schemas/AcademyMaterialUpload'}}}},
    responses:{200:{description:'Saved material ID in data.id'},401:error,403:error,404:error,409:error,422:error},
  };
}
document['x-academy-material-pdfs'] = {listing:'Material listing _count.pdfs counts PDF attachments alongside existing _count.attachments. File links are disclosed only in authorized detail/admin contexts.',access:'Existing private file endpoint and enrollment/release checks remain unchanged.'};
document.paths['/api/v1/academy/courses/{courseId}/questions'] = {post:{
  tags:['Academy'],summary:'Submit a private question with a topic title',
  description:'Authenticated participant with active profile after initial password change and enrolled in the selected course. New questions require title (3–191 characters) and question (10–3000). The owner is always resolved from the signed-in user; supplied profile/user IDs never select another account. Existing untitled questions remain unchanged. Titles remain private under the same discussion authorization.',
  security:[{bearerAuth:[]}],parameters:[{name:'courseId',in:'path',required:true,schema:{type:'string'}}],
  requestBody:{required:true,content:json({type:'object',required:['title','question'],properties:{title:{type:'string',minLength:3,maxLength:191},question:{type:'string',minLength:10,maxLength:3000}}})},
  responses:{200:{description:'Question saved'},401:error,403:error,404:error,422:error},
}};
for (const suffix of ['learning/discussions','learning/discussions/{id}','teacher/questions','teacher/questions/{id}']) {
  document.paths['/api/v1/academy/'+suffix].get.description += ' Each discussion includes title (string or null for legacy records); title never changes the ownership/access rules.';
}
const academyOwnProfile = {
  type:'object',additionalProperties:false,required:['name','code','email','nis','phone','address','gender','cohortName','profession','expertise'],
  properties:{name:{type:'string'},code:{type:['string','null']},email:{type:['string','null']},nis:{type:['string','null']},phone:{type:['string','null']},address:{type:['string','null']},profession:{type:['string','null'],maxLength:191},expertise:{type:['string','null'],maxLength:1000},gender:{type:['string','null'],enum:['IKHWAN','AKHWAT',null]},cohortName:{type:['string','null'],description:'Assigned cohort title only; read-only.'}},
};
document.paths['/api/v1/academy/profile'] = {get:{
  tags:['Academy'], summary:'Read the signed-in participant profile',
  description:'Authenticated active account only. Always resolves participant by authenticated user; no userId/profileId input selects another account. Available before the initial password change. Returns own assigned cohort title only and Cache-Control: no-store, private. No password hash, token, other cohort metadata or other users are returned.',
  security:[{bearerAuth:[]}], responses:{200:{description:'Own profile',content:json({type:'object',required:['data'],properties:{data:academyOwnProfile}})},401:error,403:error,404:error},
}};
document.paths['/api/v1/academy/profile'].put = {
  tags:['Academy'],summary:'Update own participant contact details, profession and expertise',
  description:'Authenticated active participant after initial password change. Strict allowlist rejects every field except name, email, phone, address, profession, expertise, including selectors, cohort, gender and account/participant codes. Email is optional for legacy clients; when sent it must be nonempty RFC email, maximum 191 characters, normalized to lowercase without surrounding spaces, and unique across accounts (case insensitive, excluding self). Profession is required (2–191 characters) on every update; expertise optional/nullable (max 1000), omitted preserves current value, empty/null clears it. Existing accounts may have null profession until saved. Own Core user name/email and Academy contact/professional fields are saved atomically; password, identifiers and memberships are preserved. Indonesian phone prefixes 08/+628/628 and spaces/hyphens normalize to 628 digits. Returns updated own profile with no-store, private.',
  security:[{bearerAuth:[]}],requestBody:{required:true,content:json({type:'object',additionalProperties:false,required:['name','phone','address','profession'],properties:{name:{type:'string',minLength:2,maxLength:100},email:{type:'string',format:'email',maxLength:191},phone:{type:'string',description:'Indonesian mobile number, normalized to ^628[0-9]{7,12}$.'},address:{type:'string',maxLength:2000},profession:{type:'string',minLength:2,maxLength:191},expertise:{type:['string','null'],maxLength:1000}}})},
  responses:{200:{description:'Updated own profile',content:json({type:'object',required:['data'],properties:{data:academyOwnProfile}})},401:error,403:error,404:error,422:error},
};
document.paths['/api/v1/bantuan/applications/{id}/actions/survey_revise'] = {post:{tags:['Bantuan'],summary:'Reopen the assigned verifier survey for correction',description:'Only the assigned verifier, from survey_cc_review or survey_submitted before amount approval. Returns to survey_assigned, preserves survey data and evidence, and requires resubmission through Call Center review. Version locking prevents concurrent decisions.',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version'],properties:{version:{type:'integer',minimum:1}}})},responses:{200:{description:'Survey reopened with preserved evidence'},403:error,404:error,409:error,422:error}}};
document['x-core-finance-panel-redirect'] = 'Login and auth/me return panelRedirect /admin/keuangan for non-superadmin accounts whose only active module access is Keuangan with role admin, finance_admin, treasurer or operator. Disabled modules and retired roles do not receive this redirect. Shared accounts and superadmins retain the existing landing behavior.';
const login = document.paths['/api/v1/auth/login'].post;
login.requestBody.content['application/json'].schema.properties.pwa = {type:'boolean',description:'Bantuan PWA login. Requires active module access. Issues a persistent 30-day cookie/token exempt from the shorter Sanctum browser age. Explicit logout, account deactivation and token revocation still apply.'};
document['x-bantuan-verifier-intake-edit'] = 'Verifiers may correct applications they created during draft, needs_data, screening, review1, survey_assignment, survey_assigned and bypass_review. Existing source restrictions, authorization, completeness and optimistic locking apply. Other users and approved applications are not unlocked.';
for (const module of ['tanwir','ojol']) {
  const media = {type:'object',required:['index','name','mime','size'],properties:{index:{type:'integer',minimum:0,maximum:9},name:{type:'string',maxLength:191},mime:{type:'string'},size:{type:['integer','null'],minimum:0}}};
  document.paths[`/api/v1/${module}/submissions`] = {post:{tags:[module],summary:'Submit one or multiple private audio/video files',description:'Participant in the assigned task group, before deadline. 1–10 files, combined maximum 50 MiB. Every file is inspected and must match the task type. Legacy file field remains supported but cannot be combined with files. Atomically replaces the entire rejected attempt; pending/approved submissions reject duplicates. One review and attempt count per batch.',security:[{bearerAuth:[]}],requestBody:{required:true,content:{'multipart/form-data':{schema:{type:'object',required:['taskId'],properties:{taskId:{type:'string'},file:{type:'string',format:'binary'},files:{type:'array',minItems:1,maxItems:10,items:{type:'string',format:'binary'}}},oneOf:[{required:['file']},{required:['files']}]}}}},responses:{200:{description:'Batch submitted for review'},403:error,404:error,409:error,422:error}}};
  document.paths[`/api/v1/${module}/files/submission/{id}`] = {get:{tags:[module],summary:'Play a private submission attachment',description:'Same owner/assigned teacher/module-admin authorization for every file; index defaults to zero for legacy players. Private no-store; storage paths are not exposed in files metadata.',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}},{name:'index',in:'query',schema:{type:'integer',minimum:0,maximum:9,default:0}}],responses:{200:{description:'Authorized media stream'},403:error,404:error,422:error}}};
  document.components.schemas[`${module}SubmissionMedia`] = {type:'array',maxItems:10,items:media,description:'files returned in authorized teacher-review and student-task detail. Legacy single-file submissions return one item.'};
}
document['x-bantuan-other-intake'] = {
  discriminator:'applicant.intakeType=other',
  description:'Custom requests always use source online and program Lainnya. Applicant identity fields name/nik/street/phone represent the reporter, not a fictitious individual beneficiary. Required reporterRelationship, otherCategory (Proposal, Sedekah air bersih, Renovasi rumah, Lainnya), customTitle, problem, customBudget. applicationNotes and multiple captioned supporting photos are optional. Drafts require name and 16-digit nik; other fields may be incomplete. Legacy new/returning intake remains unchanged.',
  workflow:'submit -> screening (stage-one reviewers: Call Center/approver/chair/survey_approver) -> screen_pass -> review2 (Approver/chair amount approval) -> approved -> assign_distributor (Call Center selects verifier/volunteer) -> fund_ready -> fund_submitted -> fund_approved -> disburse -> disbursed -> handover -> completed. No survey. Call Center may record handover via manual-processes on behalf of the assigned distributor. Existing role, independent approval, funding group and optimistic version guards apply.',
  transfer:'All disbursement report fields and transfer proof are optional for every intake. Missing, null or blank transferDate defaults to today; a supplied date cannot be later than today. Missing, null or blank transferAmount defaults to the approved amount; supplied amounts must be positive integers equal to the approved amount. account, bank, recipientName and recipientRelationship are nullable strings up to 191 characters. Provided recipient metadata is encrypted; effective date and amount are audited. Available fresh evidence is consumed normally. Role, status, version and financial guards remain enforced. Handover report and evidence requirements remain unchanged.',
};
document.paths['/api/v1/bantuan/applications/{id}/actions/other_report']={post:{tags:['Bantuan'],summary:'Add an optional report after direct custom-request transfer',description:'Only completed other intake. Call Center, treasurer or module admin. Preserves completion status/date and amount; updates report with audit trail. Supporting photos can be appended privately at completed stage by these roles.',security:[{bearerAuth:[]}],parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version','handover'],properties:{version:{type:'integer',minimum:1},handover:{type:'object',required:['date','notes'],properties:{date:{type:'string',format:'date'},notes:{type:'string',maxLength:5000}}}}})},responses:{200:{description:'Completed application with optional report'},403:error,404:error,409:error,422:error}}};
document['x-bantuan-survey-household'] = {
  survey: {sunnahKnowledge: {type:'string',enum:['Ya','Tidak','Sudah mulai'],requiredFor:['survey_submit','survey_review_submit']}},
  description:'Final survey submission/review (including manual-processes) validates merged saved applicant data. dependents must be a structured array matching dependentCount, with name, relationship, gender, age and status per person. Zero dependents uses an empty array. When housing contains kontrak/sewa/rent, rent must be a positive integer and rentPeriod bulan/tahun, also on final intake. Partial drafts remain allowed. Existing saved rent is retained when omitted by survey. Approver detail includes applicant rent/period/dependents and survey sunnahKnowledge. No migration; old completed records are not changed.',
};
document.paths['/api/v1/teknisi/profile'] ??= {};
document.paths['/api/v1/teknisi/profile'].put = {
  tags:['Teknisi'],summary:'Update own operational technician profile',security:[{bearerAuth:[]}],
  description:'Active technician only. Updates own User.name, technician display name and participant phone/address atomically. Rejects userId/id/nip/role/outletId/isActive. Does not change assignment or login code. 10/minute; no-store private.',
  requestBody:{required:true,content:json({type:'object',required:['name','phone','address'],properties:{name:{type:'string',minLength:2,maxLength:191},phone:{type:'string',maxLength:32,description:'8-15 digits, optional plus/spaces/parentheses/hyphens, normalized on save'},address:{type:'string',maxLength:1000}}})},responses:{200:{description:'Own name, phone, address and nip'},401:error,403:error,404:error,422:error,429:error}
};
document.paths['/api/v1/bantuan/applications/{id}/actions/revise_amount']={post:{tags:['Bantuan'],summary:'Correct approved amount before funding submission',security:[{bearerAuth:[]}],description:'Independent Approver/chair, or module admin. Only approved/fund_ready, no active funding group. Preserves status/assignment; increments version and audits old/new amount and reason. Funding group creation and correction serialize on application lock.',parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version','amount','reason'],properties:{version:{type:'integer',minimum:1},amount:{type:'integer',minimum:1,maximum:9000000000000},reason:{type:'string',minLength:5,maxLength:5000}}})},responses:{200:{description:'Corrected application'},403:error,404:error,409:error,422:error}}};
document.paths['/api/v1/bantuan/applications/{id}/admin-correction']={put:{tags:['Bantuan'],summary:'Audited administrative correction at any application stage',security:[{bearerAuth:[]}],description:'Superadmin/Bantuan admin only. Requires optimistic version, reason >=10 characters and confirmation matching application number. Updates status, amount, assigned verifier/distributor, transfer/completion dates, survey and handover. Financial stages require amount, accountable distributor and dates. Does not transfer money. Original documents and historical funding snapshots remain. Active funding group requires explicit releaseFundingGroup=true: marks entire group rejected, releases all members to fund_ready, audits each, then applies correction. Group/application locks serialize decisions and stale versions reject. Identity/demographics remain editable via existing PUT applications/{id}. No migration.',parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version','reason','confirmation','status'],properties:{version:{type:'integer',minimum:1},reason:{type:'string',minLength:10,maxLength:5000},confirmation:{type:'string'},releaseFundingGroup:{type:'boolean'},status:{type:'string'},amount:{type:['integer','null'],minimum:1,maximum:9000000000000},source:{type:'string',enum:['online','walk_in','bypass']},program:{type:'string',maxLength:191},region:{type:['string','null']},fundReference:{type:['string','null']},manualVerifierName:{type:['string','null']},manualVerifierPhone:{type:['string','null']},manualDistributorName:{type:['string','null']},manualDistributorPhone:{type:['string','null']},transfer:{type:'object',properties:{bank:{type:['string','null']},account:{type:['string','null']},recipientName:{type:['string','null']},recipientRelationship:{type:['string','null']}}},verifierId:{type:['string','null']},distributorId:{type:['string','null']},disbursedAt:{type:['string','null'],format:'date'},completedAt:{type:['string','null'],format:'date'},survey:{type:['object','null']},handover:{type:['object','null']}}})},responses:{200:{description:'Corrected application id and new version; private no-store'},401:error,403:error,404:error,409:error,422:error,429:error}}};
document.components.schemas.SarsipGalleryPhoto = {
  type:'object', additionalProperties:false, required:['id','image','caption'],
  properties:{id:{type:'string',maxLength:64},image:{type:'string',maxLength:191,pattern:'^/uploads/sarsip/[a-fA-F0-9-]{36}\\.(?:jpg|png|webp|gif|bmp|avif)$'},caption:{type:['string','null'],maxLength:500}},
};
document.components.schemas.SarsipGallery = {type:'array',maxItems:12,items:{$ref:'#/components/schemas/SarsipGalleryPhoto'}};
for (const resource of ['entries','beneficiaries']) {
  for (const [suffix,method] of [['','post'],['/{id}','put']]) {
    const path = `/api/v1/sarsip/${resource}${suffix}`;
    document.paths[path] ??= {};
    document.paths[path][method] = {tags:['Sarsip'],summary:`Save SARSIP ${resource} with optional gallery`,security:[{bearerAuth:[]}],
      description:'Requires active SARSIP admin access. Existing content fields remain required. Optional gallery is at most 12 photos uploaded through SARSIP; IDs must be distinct. Omitting gallery preserves existing photos; [] clears references without deleting stored files. Photos/captions become public only when the content is published.',
      ...(suffix ? {parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}]} : {}),
      requestBody:{required:true,content:json({type:'object',properties:{gallery:{$ref:'#/components/schemas/SarsipGallery'}}})},responses:{[method==='post'?201:200]:{description:'Saved content'},401:error,403:error,404:error,422:error}};
  }
  document.paths[`/api/v1/sarsip/${resource}`].get = {tags:['Sarsip'],summary:`Published SARSIP ${resource}`,description:'Paginated public rows include gallery (empty array for no photos). Archived/draft rows are excluded; beneficiaries expose only id, publicName, category, amount, image and gallery, never internal identity/contact/location/notes.',responses:{200:{description:'Paginated public content with gallery'}}};
}

document.components.schemas.AidApplicantHistory = {type:'object',properties:{id:{type:'string'},number:{type:'string'},program:{type:'string'},status:{type:'string'},amount:{type:['integer','null']},createdAt:{type:'string',format:'date-time'},createdByName:{type:['string','null']},intakeRole:{type:['string','null']},source:{type:'string'},disbursedAt:{type:['string','null'],format:'date'},completedAt:{type:['string','null'],format:'date'},handedOverAt:{type:['string','null'],format:'date'},handedOverAmount:{type:['integer','null']}}};
document.paths['/api/v1/bantuan/duplicate-check']={post:{tags:['Bantuan'],security:[{bearerAuth:[]}],summary:'Find prior applications for an exact NIK within own access scope',description:'Does not block intake. Both count and applications are access-scoped. Also used as duplicateApplications in application detail. Handover dates/amounts come from the handover report; transfer and completion dates remain separate. No raw NIK or private handover notes in response.',requestBody:{required:true,content:json({type:'object',required:['nik'],properties:{nik:{type:'string',pattern:'^[0-9]{16}$'},excludeId:{type:'string'}}})},responses:{200:{description:'Scoped prior history',content:json({type:'object',properties:{data:{type:'object',properties:{count:{type:'integer'},applications:{type:'array',items:{$ref:'#/components/schemas/AidApplicantHistory'}}}}}})},401:error,403:error,422:error}}};

document.paths['/api/v1/keuangan/overview'] = { get: {
  tags: ['Keuangan'], summary: 'Read-only finance foundation overview', security: [{bearerAuth: []}],
  description: 'Active Core account and Keuangan module access required. Module starts inactive; only Core superadmin can preview inactive modules. Unknown roles denied. Counts expenses across this module only; approval count is own waiting assignments only. Null counters mean no capability. No recipient, amount, notes, IDs, ledger balance or credentials. No business writes or legacy import. Cache-Control no-store, private.',
  responses: {200: {description: 'Authorized overview', content: {'application/json': {schema: {
    type: 'object', additionalProperties: false, required: ['data'], properties: {data: {
      type: 'object', additionalProperties: false, required: ['phase','readOnly','role','roleLabel','permissions','counts'], properties: {
        phase: {const:'foundation'}, readOnly: {const:true}, role: {enum:['superadmin','admin','finance_admin','treasurer','approver','operator']}, roleLabel:{type:'string'},
        permissions:{type:'object',additionalProperties:false,required:['readMasters','readApprovals','manageAccounts'],properties:Object.fromEntries(['readMasters','readApprovals','manageAccounts'].map(name=>[name,{type:'boolean'}]))},
        counts:{type:'object',additionalProperties:false,required:['expenses','sources','categories','myPendingApprovals'],properties:{expenses:{type:'integer',minimum:0},...Object.fromEntries(['sources','categories','myPendingApprovals'].map(name=>[name,{type:['integer','null'],minimum:0}]))}},
      },
    }},
  }}}}, 401:{description:'Unauthenticated or inactive account'},403:{description:'Module inactive, no access or role denied'},404:{description:'Module not registered'}},
}};

applyAcademyTodayContract(document);
applyAcademyProgressContract(document);
applyTanwirTaskRecapContract(document);
applySantunanContract(document);
applyKeuanganContract(document);
applyKeuanganApplicationContract(document);
applyRapatContract(document);

const disbursementReportProperties = {
  transferDate: {type:['string','null'],format:'date',description:'Optional; absent/null/blank defaults to today. Cannot be later than today.'},
  transferAmount: {type:['integer','null'],minimum:1,description:'Optional; absent/null/blank defaults to approved amount. Supplied amount must equal approved amount.'},
  ...Object.fromEntries(['account','bank','recipientName','recipientRelationship'].map(name => [name,{type:['string','null'],maxLength:191}])),
};
document.paths['/api/v1/bantuan/applications/{id}/actions/disburse'] = {post: {
  tags:['Bantuan'],summary:'Record an application disbursement',security:[{bearerAuth:[]}],
  description:document['x-bantuan-other-intake'].transfer + ' Treasurer, module admin or Superadmin; fund_approved only. Does not transfer money or complete handover.',
  parameters:[{name:'id',in:'path',required:true,schema:{type:'string',format:'uuid'}}],
  requestBody:{required:true,content:json({type:'object',required:['version'],properties:{version:{type:'integer',minimum:1},...disbursementReportProperties}})},
  responses:{200:{description:'Application with disbursed status and incremented version; private no-store'},401:error,403:error,404:error,409:error,422:error},
}};
Object.assign(document.paths['/api/v1/bantuan/applications/{id}/manual-processes'].post.requestBody.content['application/json'].schema.properties, disbursementReportProperties);
document.paths['/api/v1/bantuan/disbursements'] = {post: {
  tags: ['Bantuan'], summary: 'Record mass disbursement to separate recipients', security: [{bearerAuth: []}],
  description: 'Treasurer, module admin or Superadmin only. Records transfers already performed; does not transfer money. One atomic transaction locks applications in stable ID order and performs the normal disburse workflow for every row. Different distributors, banks and accounts are allowed. Every application must be fund_approved with its current version and transferAmount equal to its approved amount. Recipient metadata and transferDate are stored encrypted and audited for ordinary and other intake. All report fields and transfer proof are optional for ordinary and other intake. Absent/null/blank date defaults to today and amount defaults to the approved amount. Supplied dates cannot be future; supplied amounts must be positive integers equal to the approved amount. Recipient fields are nullable strings of at most 191 characters. Workflow consumes available proof and notifies each assigned distributor. Any missing record, stale version, invalid supplied amount/date/recipient or invalid status rolls back applications, evidence usage, events and notifications. Legacy batch endpoint is unchanged. Private no-store response.',
  requestBody: {required: true, content: json({type: 'object', required: ['items'], properties: {
    transferDate: {type: ['string','null'], format: 'date', description: 'Optional actual transfer date, no later than today; absent/null/blank defaults to today'},
    items: {type: 'array', minItems: 1, maxItems: 50, description: 'Distinct application IDs (case insensitive)', items: {
      type: 'object', required: ['id','version'], properties: {
        id: {type:'string',format:'uuid'}, version: {type:'integer',minimum:1}, transferAmount: {type:['integer','null'],minimum:1,description:'Optional; absent/null/blank defaults to approved amount. Supplied value must equal approved amount.'},
        ...Object.fromEntries(['bank','account','recipientName','recipientRelationship'].map(name => [name,{type:['string','null'],maxLength:191}])),
      },
    }},
  }})},
  responses: {200: {description: 'All disbursements recorded', content: json({type:'object',required:['data'],properties:{data:{type:'object',required:['count','items'],properties:{count:{type:'integer',minimum:1,maximum:50},items:{type:'array',minItems:1,maxItems:50,items:{type:'object',required:['id','status','version'],properties:{id:{type:'string',format:'uuid'},status:{enum:['disbursed']},version:{type:'integer',minimum:2}}}}}}}})},401:error,403:error,404:error,409:error,422:error},
}};

document.paths['/api/v1/bantuan/applications'] ??= {};
document.paths['/api/v1/bantuan/applications'].get = {
  tags:['Bantuan'], summary:'List authorized aid applications with configurable pagination', security:[{bearerAuth:[]}],
  description:'Existing role, assignment, search, stage and detailed filters remain enforced. perPage accepts any integer from 1 to 500, including custom sizes; default 20. Page-size changes do not widen access or affect bulk-action limits. Private no-store response. The data array can contain fewer than per_page records on the last page.',
  parameters:[{name:'perPage',in:'query',schema:{type:'integer',minimum:1,maximum:500,default:20}},{name:'page',in:'query',schema:{type:'integer',minimum:1,default:1}}],
  responses:{200:{description:'Authorized data array and current_page, last_page, total, per_page pagination metadata'},401:{description:'Authentication required'},403:{description:'Module access denied'},422:{description:'Invalid filters or page size outside 1–500'}},
};

const articleInput = {type:'object',required:['title','content','status'],properties:{
  title:{type:'string',minLength:1,maxLength:191},content:{type:'string',minLength:1,maxLength:1000000,description:'Plain text with safe Markdown headings, lists, quotations and HTTP(S) links; raw HTML is never executed.'},
  author:{type:['string','null'],maxLength:191},source:{type:['string','null'],maxLength:10000},
  category:{type:['string','null'],enum:['zakat','qurban','infak_sedekah','lainnya',null]},status:{type:'string',enum:['draft','published']},
}};
document.components.schemas.LazsipArticleInput = articleInput;
document.components.schemas.LazsipArticle = {...articleInput,required:['id','title','content','status','createdAt'],properties:{...articleInput.properties,id:{type:'string'},createdAt:{type:'string',format:'date-time'}}};
for (const admin of [false,true]) {
  for (const detail of [false,true]) {
    const path = `/api/v1/lazsip/${admin?'admin/':''}articles${detail?'/{id}':''}`;
    document.paths[path] = {get:{tags:['Lazsip'],summary:`Read ${admin?'editorial':'published'} articles${detail?' detail':''}`,security:admin?[{bearerAuth:[]}]:[],
      description:admin?'Requires active LAZSIP module access, following existing content management permissions. Includes drafts.':'Only published articles are visible. Draft detail returns 404. Card excerpt is derived from content; no cover image required.',
      parameters:detail?[{name:'id',in:'path',required:true,schema:{type:'string'}}]:[{name:'page',in:'query',schema:{type:'integer',minimum:1}},{name:'per_page',in:'query',schema:{type:'integer',minimum:1,maximum:100,default:100}}],
      responses:{200:{description:detail?'Article in data envelope':'Paginated articles with current_page, last_page, total and per_page'},404:{description:'Article not found or unpublished'},...(admin?{401:{description:'Authentication required'},403:{description:'Module access denied'}}:{})},
    }};
  }
}
for (const [method,detail] of [['post',false],['put',true],['delete',true]]) {
  const path=`/api/v1/lazsip/articles${detail?'/{id}':''}`;
  document.paths[path]??={};
  document.paths[path][method]={tags:['Lazsip'],summary:`${method==='post'?'Create':method==='put'?'Update':'Delete'} article`,security:[{bearerAuth:[]}],
    description:'Same active LAZSIP content management permissions as news. Optional author/source/category may be null; omission preserves existing values on update. Only title, content and status are required.',
    parameters:detail?[{name:'id',in:'path',required:true,schema:{type:'string'}}]:[],
    ...(method==='delete'?{}:{requestBody:{required:true,content:{'application/json':{schema:{$ref:'#/components/schemas/LazsipArticleInput'}}}}}),
    responses:{[method==='post'?201:200]:{description:method==='post'?'Created article, id, ok and Location header':'Success'},401:{description:'Authentication required'},403:{description:'Module access denied'},404:{description:'Not found'},422:{description:'Invalid fields'}},
  };
}

document.paths['/api/v1/bantuan/dashboard']={get:{tags:['Bantuan'],summary:'Read authorized aid statistics and current task counts',security:[{bearerAuth:[]}],description:'Application byStatus and taskCounts.survey/distribution retain existing access and assignment scopes. taskCounts.stage_one_review and applications?task=stage_one_review share eligible stage-one decisions, including own applications from any intake source for Call Center/stage-one approvers and excluding self-survey. Additive taskCounts.proposal_review counts only screening-stage proposals eligible for the current reviewer, excluding unauthorized self decisions; the applications task=proposal_review filter uses the identical scope without an age cutoff. Roles: admin, Call Center, approver, chair, survey_approver. Empty for other dashboard viewers. Additive santunanTasks counts transfer_pending for Admin/Treasurer, and handover_pending only for Admin or the assigned primary Volunteer/eligible companion. Completed santunan excluded; no age limit. These task counters are not period-filtered financial summaries. Consumers must treat missing task counter objects or failed reads as unknown, never zero. UI refreshes work counts alongside notifications every 15 seconds while visible, and on focus/visibility return.',responses:{200:{description:'Data envelope with existing dashboard fields and santunanTasks',content:{'application/json':{schema:{type:'object',properties:{data:{type:'object',properties:{santunanTasks:{type:'object',required:['transfer_pending','handover_pending'],properties:{transfer_pending:{type:'integer',minimum:0},handover_pending:{type:'integer',minimum:0}}}}}}}}}},401:{description:'Authentication required'},403:{description:'Module access denied'}}}};

document['x-lazsip-optional-campaign-code']={field:'uniqueCode',phase:'optional-writes',input:{type:['string','null'],pattern:'^(?:[0-9]{2})?$',required:false},behavior:'Missing create/null/blank disables suffix; omitted update preserves current value. Nonempty codes remain unique two-digit strings. Configured codes are enforced server-side, regardless of donor input. Deploy only after all serving payment readers and rollback targets support absent codes; migration remains unchanged.'};
for(const [path,method] of [['/api/v1/lazsip/campaigns','post'],['/api/v1/lazsip/campaigns/{id}','put']]){
 document.paths[path]??={};
 const operation=document.paths[path][method]??={tags:['Lazsip'],summary:method==='post'?'Create a campaign':'Update a campaign',security:[{bearerAuth:[]}],parameters:method==='put'?[{name:'id',in:'path',required:true,schema:{type:'string'}}]:[],responses:{[method==='post'?201:200]:{description:'Campaign saved'},401:{description:'Authentication required'},403:{description:'Module access denied'},404:{description:'Campaign not found'},422:{description:'Invalid fields or duplicate nonempty code'}}};
 operation.requestBody??={required:true,content:{'application/json':{schema:{
  type:'object',required:['title','description','isPinned','status'],properties:{
   title:{type:'string',maxLength:191},description:{type:'string',maxLength:1000000},
   targetAmount:{type:['integer','null'],minimum:0,maximum:2147483647},image:{type:['string','null'],maxLength:191},
   isPinned:{type:'boolean'},status:{enum:['active','completed']},
   documentationPhotos:{type:['array','null'],items:{type:'object'}}
  }
 }}}};
 const schema=operation.requestBody.content['application/json'].schema;
 schema.properties.uniqueCode={type:['string','null'],pattern:'^(?:[0-9]{2})?$',description:'Optional admin input. Missing create/null/blank disables suffix; omitted update preserves the code. Configured codes remain mandatory at checkout and cannot be disabled by donor input.'};
 schema.required=(schema.required??[]).filter(field=>field!=='uniqueCode');
}

// LAZSIP affiliate accounts use Core identities and cookies, never operational module access.
const affiliateFields = {
 name:{type:'string',minLength:2,maxLength:100}, email:{type:'string',format:'email',maxLength:191},
 phone:{type:'string',pattern:'^\\+?[0-9]{8,15}$',maxLength:30},
};
const affiliatePassword = {type:'string',minLength:12,maxLength:72,writeOnly:true,description:'Maximum 72 UTF-8 bytes; confirmed by password_confirmation.'};
const affiliateDataSchema = {type:'object',additionalProperties:false,required:['id','name','email','phone','isActive','joinedAt','referralCode','referralPath','features'],properties:{
 id:{type:'string'},name:{type:'string'},email:{type:'string',format:'email'},phone:{type:['string','null']},isActive:{type:'boolean'},joinedAt:{type:'string',format:'date-time'},referralCode:{type:['string','null'],pattern:'^[a-f0-9]{20}$'},referralPath:{type:['string','null'],pattern:'^/lazsip/r/[a-f0-9]{20}$'},
 features:{type:'object',additionalProperties:false,required:['referralTracking','commissions','withdrawals'],properties:{referralTracking:{type:'boolean',const:false},commissions:{type:'boolean',const:false},withdrawals:{type:'boolean',const:false}}},
}};
document.components.schemas.LazsipAffiliate = affiliateDataSchema;
const affiliateReply = {description:'Own affiliate profile only. Cache-Control: no-store, private. No tokens, passwords, donor details, financial balances or role grants in the body.',headers:{'Cache-Control':{schema:{type:'string',const:'no-store, private'}}},content:json({type:'object',additionalProperties:false,required:['data'],properties:{data:{$ref:'#/components/schemas/LazsipAffiliate'}}})};
document.paths['/api/v1/lazsip/affiliate/registrations'] = {post:{
 tags:['LAZSIP'],summary:'Register and immediately sign in as an affiliate',
 description:'Public when LAZSIP is available. 5 requests/minute per IP. Creates an active Core User with automatically generated AccountCodes identity and an active affiliate profile atomically; no admin approval, module_access, role or superadmin privilege. Existing email (case insensitive) returns 422 and must use the same email and ERP password on the affiliate sessions endpoint. Sets the standard HttpOnly, SameSite=Lax sip_session cookie with Core browser token policy. No commission, referral attribution or payouts are created.',
 requestBody:{required:true,content:json({type:'object',required:['name','email','phone','password','password_confirmation'],properties:{...affiliateFields,password:affiliatePassword,password_confirmation:{...affiliatePassword}}})},
 responses:{201:{...affiliateReply,headers:{...affiliateReply.headers,Location:{schema:{type:'string'},description:'URI of affiliate/me'},'Set-Cookie':{schema:{type:'string'},description:'Opaque HttpOnly session cookie. Secure on HTTPS deployment.'}}},403:error,404:error,422:error,429:error}
}};
document.paths['/api/v1/lazsip/affiliate/sessions'] = {post:{
 tags:['LAZSIP'],summary:'Sign in or join affiliate membership with an existing Core account',
 description:'Uses module-specific email validation and a limiter of 5 attempts per normalized lowercase email and IP per minute. Verifies the existing Core user password hash and issues sessions through Core TokenIssuer. ERP login elsewhere continues to use account codes. Active ERP accounts may join automatically without changing existing module permissions. A suspended affiliate remains suspended (403); incorrect, unknown or inactive Core credentials return 401. Public module availability applies. Sets sip_session HttpOnly cookie, never a token in the response. Remember follows Core cookie/token policy.',
 requestBody:{required:true,content:json({type:'object',required:['email','password'],properties:{email:{type:'string',format:'email',maxLength:191},password:{type:'string',maxLength:72,writeOnly:true},remember:{type:'boolean'}}})},
 responses:{200:affiliateReply,401:error,403:error,404:error,422:error,429:error}
}};
document.paths['/api/v1/lazsip/affiliate/me'] = {
 get:{tags:['LAZSIP'],summary:'Read own active affiliate profile',security:[{bearerAuth:[]}],description:'Core authentication plus active user/affiliate and public module availability. Always scopes by authenticated user; no supplied ownership identifier is accepted. Reads never create membership.',responses:{200:affiliateReply,401:error,403:error,404:error}},
 put:{tags:['LAZSIP'],summary:'Replace own affiliate contact profile',security:[{bearerAuth:[]}],description:'Full replacement of name, email and phone only. Name/email update the shared Core account. Code, ownership, roles and status are server controlled. Conflicting email rejects the complete update atomically. 10 requests/minute; no-store, private.',requestBody:{required:true,content:json({type:'object',required:['name','email','phone'],properties:affiliateFields})},responses:{200:affiliateReply,401:error,403:error,404:error,422:error,429:error}}
};

document.paths['/api/v1/lazsip/affiliate/referrals/{code}'] = {get:{tags:['LAZSIP'],summary:'Resolve an active affiliate referral link',description:'Public metadata only: returns the same random code, never affiliate identity/contact. Requires active LAZSIP, affiliate and Core account. Invalid/inactive codes return 404. Read only; does not record visits, attribute payments or create commissions. Rate limited to 60/minute/IP. no-store.',parameters:[{name:'code',in:'path',required:true,schema:{type:'string',pattern:'^[a-f0-9]{20}$'}}],responses:{200:{description:'Active public code',headers:{'Cache-Control':{schema:{type:'string',const:'no-store, private'}}},content:json({type:'object',required:['data'],additionalProperties:false,properties:{data:{type:'object',additionalProperties:false,required:['referralCode'],properties:{referralCode:{type:'string',pattern:'^[a-f0-9]{20}$'}}}}})},404:error,429:error}}};
document['x-bantuan-intake-document-removal'] = {method:'DELETE',path:'/api/v1/bantuan/documents/{id}',policy:'Call Center intake correction stages share upload/removal eligibility. Admin, eligible Call Center/intake creator or authorized uploader may remove; creator upload/removal stages follow own intake-edit permissions; used evidence retains existing locks and survey-revision exceptions. Removal is audited soft-delete preserving encrypted bytes. Role and application visibility checks remain enforced.'};

document['x-upload-policy'] = {minimumLimitMiB:10, publicImages:{limitMiB:10,types:['JPEG','PNG','WebP','GIF','BMP','AVIF'],pdf:'Only on endpoints already permitting PDF'},privateBantuanAttachments:{limitMiB:10,formats:'any',access:'Existing role and stage restrictions; non-previewable formats use attachment download with sandbox CSP'},largerLimits:'Existing limits above 10 MiB are retained',structuredImport:'Excel/CSV and specialized media fields retain parser-specific formats'};

document['x-bantuan-stage-one-reconsideration'] = {states:['rejected_t1','review1'],edit:'Existing applications PUT allows independent approver/chair/survey_approver to correct intake data in these states. Creation, source/type restrictions and other-stage permissions remain unchanged. Version required; before/after audit retained.',reopen:'POST applications/{id}/actions/reopen requires version and reason (5–5000 characters). Independent approver/chair/survey_approver may reopen rejected_t1 or cancelled ordinary intake (not bypass/other) directly to review1, including legacy walk-in records without intake_role; any currently authorized stage-one reviewer may decide, without requiring the previous decision actor; survey_approver cannot reopen other states. Then review1_approve follows normal authorization. Existing rejection events/documents are retained.'};
document['x-user-facing-errors']={message:'Indonesian field-specific explanation; no diagnostic suffix',details:'Field keyed Indonesian messages with row number for nested arrays',diagnostics:'diagnosticCode/requestId remain separate metadata and X-Request-ID; never interpolate them into form messages'};
document['x-lazsip-offline-donors'] = {input:'offlineDonorCount: optional integer 0..2147483647; default zero; omitted update preserves, null resets to zero',purpose:'Actual historical/offline donors not already represented by website transactions. Do not enter donors already recorded manually.',representation:'recordedDonorCount counts distinct donor IDs across paid legacy and current campaign transactions; donorCount = offlineDonorCount + recordedDonorCount. Pending payments excluded; repeat donor IDs counted once. Public displays combined total.'};
for (const [path, method] of [['/api/v1/lazsip/campaigns','post'],['/api/v1/lazsip/campaigns/{id}','put']]) {
 document.paths[path][method].requestBody.content['application/json'].schema.properties.offlineDonorCount = {type:['integer','null'],minimum:0,maximum:2147483647,description:'Historical/offline donors not already recorded in website transactions. Optional; null resets to zero.'};
}
document.paths['/api/v1/bantuan/applications/{id}/actions/review1_reconsider']={post:{tags:['Bantuan'],summary:'Reconsider accepted stage-one decision before survey work',security:[{bearerAuth:[]}],description:'Call Center, approver, chair, survey_approver or admin. Only survey_assignment/survey_assigned for ordinary intake, with no survey content and no active funding group. Requires current version and reason. Returns to review1 and unassigns verifier; preserves evidence and audited previous assignment/decision, notifies prior verifier and stage-one reviewers. Normal independent decision permissions still apply after reconsideration.',parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version','reason'],properties:{version:{type:'integer',minimum:1},reason:{type:'string',minLength:5,maxLength:5000}}})},responses:{200:{description:'Application returned to review1'},401:error,403:error,404:error,409:error,422:error}}};
document['x-contributor-session-boundary']={login:'KZ codes rejected on ordinary Core and other module login screens. Use LAZSIP contributor/sessions only. No session cookie is issued by rejected login.',session:'Dedicated KZ accounts and lazsip-contributor tokens (including existing wildcard tokens) expose empty Core module grants and panelRedirect /lazsip/kontributor. Only own contributor/me endpoints, auth/me and logout are permitted by user.active. Direct /admin pages redirect to own portal. Separate staff/Core sessions remain unchanged.',abilities:['lazsip-contributor']};
document.components.schemas.BantuanApplicantPhone={type:'string',minLength:1,maxLength:191,description:'Required on completed intake, optional on drafts. Free text: a telephone number with family/contact notes or Tidak punya nomor HP. Preserved verbatim.'};
document['x-bantuan-stage-one-own-approval']={actions:['review1_approve','screen_pass'],allowed:'Call Center, survey_approver, approver and chair may approve their own application at stage one regardless of intake source, including online and proposals. Own assigned surveys remain excluded. Requester-only access cannot approve. Later financial approval and self rejection restrictions remain unchanged.',task:'stage_one_review provides matching eligible list and dashboard counts.'};
document['x-bantuan-phone-validation']={accepted:'8–15 digits in string form; local/international notation, spaces, hyphens, area-code parentheses. Invisible WhatsApp directional markers ignored; nonbreaking spaces accepted. Only optional reporterPhone uses this strict format; applicant.phone is required free text up to 191 characters, including family notes or no-phone explanations.',frontend:'Reporter phone validated on step one; server draft-save errors mark fields and return to the affected step without discarding input.'};
document.paths['/api/v1/bantuan/applications/{id}/actions/correct_amount']={post:{tags:['Bantuan'],summary:'Audited aid and handover amount correction by Call Center or admin',security:[{bearerAuth:[]}],description:'Call Center, module admin or superadmin. Approved/fund_ready/fund_submitted/fund_approved/disbursed/completed/delivery_failed/returned only. No active funding group. Requires current version, reason and exact application number confirmation. Updates card amount; optional handoverAmount updates an existing report only. Preserves state, dates, evidence, transfer records and historical funding snapshots. Audits before/after amounts and handover; notifies finance and operational stakeholders. Does not initiate transfers.',parameters:[{name:'id',in:'path',required:true,schema:{type:'string'}}],requestBody:{required:true,content:json({type:'object',required:['version','amount','reason','confirmation'],properties:{version:{type:'integer',minimum:1},amount:{type:'integer',minimum:1,maximum:9000000000000},handoverAmount:{type:'integer',minimum:1,maximum:9000000000000},reason:{type:'string',minLength:10,maxLength:5000},confirmation:{type:'string',description:'Exact application number'}}})},responses:{200:{description:'Same-status application with corrected amounts and incremented version'},401:error,403:error,404:error,409:error,422:error}}};
document.paths['/api/v1/bantuan/performance']={get:{tags:['Bantuan'],summary:'Private staff performance and account activity dashboard',security:[{bearerAuth:[]}],description:'Module admin/superadmin, Call Center or observer only. All staff including inactive/historical accounts; safe identity fields only. from/to dates in Asia/Jakarta filter activity, unique survey assignments/submissions and matching assignment-episode duration. Current survey/handover backlog spans ALL dates; overdue uses surveyReminderDays and same assignment/reset actions as reminders. Shared role queues are not personal assignments and must not be summed. Optional account ID (CUID or legacy UUID) selects private paginated audit metadata (25/page) and independently paginated active tasks (taskPage, 25/page) with exact taskTotal/taskLastPage. Never exposes encrypted details, applicant identities, documents or contacts. No scoring of quality/attendance. Read-only private no-store.',parameters:[...['from','to'].map(name=>({name,in:'query',schema:{type:'string',format:'date'}})),{name:'account',in:'query',schema:{type:'string',maxLength:191}},{name:'kind',in:'query',schema:{type:'string',enum:['created','handled','submitted','handovers']}},{name:'taskPage',in:'query',schema:{type:'integer',minimum:1,maximum:1000000}},{name:'casesPage',in:'query',schema:{type:'integer',minimum:1,maximum:1000000}},{name:'page',in:'query',schema:{type:'integer',minimum:1,maximum:1000000}}],responses:{200:{description:'data: from, to, generatedAt, surveyReminderDays, accounts and nullable detail. Account includes createdApplications (creator), submittedApplications (submit actor), handledApplications (distinct application IDs with any audited action including drafts/comments), completedHandovers (handover actor), roles, region, active, activityCount/actions, period lastActivityAt, assignedSurveys, submittedSurveys, averageSurveyHours (nullable), timedSubmissions, all-time activeIntakes (own draft/needs_data), activeSurveys/activeHandovers/overdueSurveys and sharedQueue. Detail includes account, tasks, taskTotal, history, total, page and lastPage; cases/caseTotal/casePage/caseLastPage are an independent 25-row application list filtered by kind, scoped to the selected account and period.'},401:error,403:error,404:error,422:error}}};
const proposalQueuePath = document.paths['/api/v1/bantuan/applications'];
if (proposalQueuePath?.get) {
  proposalQueuePath.get.description = (proposalQueuePath.get.description ?? '') + ' task=proposal_review selects only eligible stage-one proposals (screening), with the same scope as dashboard.taskCounts.proposal_review. Admin/Call Center/approver/chair/survey_approver only; unauthorized self-decisions excluded. Ordinary screening and historical application dates are not silently folded into this queue.';
  const parameters = proposalQueuePath.get.parameters ?? [];
  const taskParameter = parameters.find(parameter => parameter.name === 'task' && parameter.in === 'query');
  if (taskParameter) taskParameter.schema = {type:'string',enum:['survey','distribution','proposal_review','stage_one_review']};
  else parameters.push({name:'task',in:'query',schema:{type:'string',enum:['survey','distribution','proposal_review','stage_one_review']}});
  proposalQueuePath.get.parameters = parameters;
}
applyLazsipContributorContract(document);
applySeoContract(document);
applySipzakatContract(document);
applySelfProfileContract(document);
applyKeuanganAccountsContract(document);
const output = `${JSON.stringify(document, null, 2)}\n`;
const target = new URL('../docs/openapi.json', import.meta.url);
if (process.argv.includes('--check')) {
  if (readFileSync(target, 'utf8').replace(/\r\n/g, '\n') !== output) {
    throw new Error('OpenAPI contract is stale. Run node api/tools/export-openapi.mjs.');
  }
} else {
  writeFileSync(target, output);
}
