import { z } from 'zod';

const indianMobileSchema = z.string().regex(/^[6-9][0-9]{9}$/, 'Enter a valid 10-digit mobile number');

export const studentRequestOtpSchema = z.object({
  enrollment_number: z.string().trim().min(1, 'Enrollment number is required').max(64),
  mobile: indianMobileSchema,
});

export const studentVerifyOtpSchema = z.object({
  enrollment_number: z.string().trim().min(1).max(64),
  otp: z.string().regex(/^\d{6}$/, 'Enter the 6-digit OTP'),
  device_id: z.string().min(1).max(128),
  device_name: z.string().min(1).max(128),
});

export const parentRequestOtpSchema = z.object({
  mobile: indianMobileSchema,
});

export const parentVerifyOtpSchema = z.object({
  mobile: indianMobileSchema,
  otp: z.string().regex(/^\d{6}$/, 'Enter the 6-digit OTP'),
  device_name: z.string().max(128).optional(),
});

export const staffLoginSchema = z.object({
  email: z.string().trim().email('Enter a valid email address'),
  password: z.string().min(1, 'Password is required'),
  device_id: z.string().min(1).max(128),
  device_name: z.string().min(1).max(128),
  platform: z.string().max(20).optional(),
  app_version: z.string().max(32).optional(),
});

export const staffVerifyOtpSchema = z.object({
  email: z.string().trim().email(),
  otp: z.string().regex(/^\d{6}$/, 'Enter the 6-digit OTP'),
  device_id: z.string().min(1).max(128),
  device_name: z.string().min(1).max(128),
  platform: z.string().max(20).optional(),
  app_version: z.string().max(32).optional(),
});

export const studentMeSchema = z.object({
  id: z.number(),
  enrollment_number: z.string(),
  name: z.string(),
  email: z.string().nullable().optional(),
  student_mobile: z.string().nullable().optional(),
  status: z.string().nullable().optional(),
  batch_id: z.number().nullable().optional(),
  photo_url: z.string().nullable().optional(),
});

export const staffMeSchema = z.object({
  id: z.number(),
  name: z.string(),
  email: z.string(),
  phone: z.string().nullable().optional(),
  status: z.string().nullable().optional(),
  roles: z.array(z.string()),
  permissions: z.array(z.string()),
  mentees: z.array(
    z.object({
      id: z.number(),
      name: z.string(),
      enrollment_number: z.string(),
      batch_id: z.number().nullable().optional(),
    }),
  ),
});

export const appConfigSchema = z.object({
  student: z.object({
    min_version: z.string(),
    latest_version: z.string(),
  }),
  staff: z.object({
    min_version: z.string(),
    latest_version: z.string(),
    apk_url: z.string(),
  }),
  maintenance_mode: z.boolean(),
  attendance_threshold: z.number(),
});

export type StudentMe = z.infer<typeof studentMeSchema>;
export type StaffMe = z.infer<typeof staffMeSchema>;
export type AppConfig = z.infer<typeof appConfigSchema>;
