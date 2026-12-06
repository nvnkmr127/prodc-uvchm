import { z } from 'zod';

export const apiErrorCodeSchema = z.enum([
  'VALIDATION_FAILED',
  'UNAUTHENTICATED',
  'FORBIDDEN',
  'NOT_FOUND',
  'RATE_LIMITED',
  'INVALID_CREDENTIALS',
  'OTP_INVALID',
  'OTP_EXPIRED',
  'PARENT_NOT_FOUND',
  'PARENT_READ_ONLY',
  'STUDENT_ACCESS_DENIED',
  'ACCOUNT_INACTIVE',
  'PHONE_REQUIRED',
  'HTTP_ERROR',
  'SERVER_ERROR',
  'NETWORK_ERROR',
]);

export type ApiErrorCode = z.infer<typeof apiErrorCodeSchema> | (string & {});

export const apiErrorSchema = z.object({
  code: z.string(),
  message: z.string(),
  errors: z.record(z.array(z.string())).optional(),
});

export type ApiErrorPayload = z.infer<typeof apiErrorSchema>;

export const apiMetaSchema = z
  .object({
    page: z.number().optional(),
    per_page: z.number().optional(),
    total: z.number().optional(),
    next_cursor: z.string().nullable().optional(),
  })
  .passthrough()
  .nullable()
  .optional();

export function apiEnvelopeSchema<T extends z.ZodTypeAny>(dataSchema: T) {
  return z.object({
    success: z.boolean(),
    data: dataSchema.nullable(),
    error: apiErrorSchema.nullable(),
    meta: apiMetaSchema,
  });
}
