import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export type RankingScope = 'section' | 'class' | 'grade_level' | 'school';

export interface RankedStudent {
  student_id: number;
  student_enrollment_id: number;
  registration_number: string;
  student_name: string;
  grade_level_name: string;
  school_class_name: string;
  section_name: string;
  marks_obtained: string;
  maximum_marks: string;
  percentage: number;
  subject_count: number;
  assessment_count: number;
}

export interface UnrankedStudent {
  student_id: number;
  student_enrollment_id: number;
  registration_number: string;
  student_name: string;
  grade_level_name: string;
  school_class_name: string;
  section_name: string;
  reason: string;
}

export interface RankingPolicy {
  status: 'provisional';
  published_only: string;
  completeness_policy: string;
  score_policy: string;
  cohort_policy: string;
}

export interface RankingResponse {
  scope: RankingScope;
  school_id: number;
  academic_year_id: number;
  term_id: number | null;
  policy: RankingPolicy;
  ranked_students: RankedStudent[];
  unranked_students: UnrankedStudent[];
}

@Injectable({ providedIn: 'root' })
export class RankingApiService {
  private readonly http = inject(HttpClient);

  list(filters: {
    school_id: number;
    academic_year_id: number;
    scope: RankingScope;
    term_id?: number;
    section_id?: number;
    school_class_id?: number;
    grade_level_id?: number;
  }): Observable<RankingResponse> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(filters)) {
      if (value !== undefined && value !== null) params = params.set(key, value);
    }
    return this.http.get<RankingResponse>(`${environment.apiUrl}/rankings`, { params });
  }
}
