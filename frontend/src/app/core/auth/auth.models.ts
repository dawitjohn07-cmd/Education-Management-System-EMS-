export interface EducationOfficerScope {
  access_level: 'global' | 'regional' | 'school';
  region_id: number | null;
  region_name: string | null;
  school_id: number | null;
  school_name: string | null;
}

export interface EmsUser {
  id: number;
  name: string;
  email: string;
  email_verified: boolean;
  must_change_password: boolean;
  roles: string[];
  schools?: Array<{ id: number; name: string }>;
  education_officer_scope?: EducationOfficerScope | null;
}

export interface ApiResponse<T> {
  data: T;
}

export interface LoginCredentials {
  email: string;
  password: string;
  remember?: boolean;
}

export interface ProfileUpdate {
  name: string;
  email: string;
  current_password: string;
}

export interface PasswordUpdate {
  current_password: string;
  password: string;
  password_confirmation: string;
}

export interface PasswordResetRequest {
  email: string;
}

export interface PasswordResetSubmission {
  email: string;
  otp: string;
  password: string;
  password_confirmation: string;
}
