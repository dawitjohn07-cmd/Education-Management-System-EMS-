import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';

@Component({
  selector: 'app-landing-page',
  standalone: true,
  imports: [RouterLink],
  template: `
    <main class="landing">
      <header class="site-header">
        <a class="brand" routerLink="/home" aria-label="EMS home">
          <span class="brand-mark" aria-hidden="true"><img src="images/ems-logo.png" alt="" width="106" height="66" /></span>
          <span><strong>EMS</strong><small>Education Management System</small></span>
        </a>
        <nav aria-label="Main navigation">
          <a href="#platform">Platform</a>
          <a href="#community">Who it serves</a>
          <a class="sign-in-link" routerLink="/login">Sign in <span aria-hidden="true">→</span></a>
        </nav>
      </header>

      <section class="hero" aria-labelledby="hero-title">
        <div class="hero-copy">
          <p class="eyebrow"><span class="live-dot"></span> One connected school community</p>
          <h1 id="hero-title">Better school days start with <span>clearer connections.</span></h1>
          <p class="hero-description">Keep learning, student records, and school operations moving together—with the right information in the right hands.</p>
          <div class="hero-actions">
            <a class="button primary" routerLink="/login">Sign in to your workspace <span aria-hidden="true">→</span></a>
            <a class="text-link" href="#platform">Explore the platform <span aria-hidden="true">↓</span></a>
          </div>
          <div class="trust-note"><span class="trust-icon" aria-hidden="true">✓</span><span>Role-based access keeps school information scoped to your responsibilities.</span></div>
        </div>
        <div class="hero-art" aria-label="Illustration of connected school information">
          <div class="orbit orbit-one"></div><div class="orbit orbit-two"></div>
          <article class="preview-card preview-main">
            <div class="preview-top"><span class="preview-logo" aria-hidden="true"><img src="images/ems-logo.png" alt="" width="106" height="66" /></span><span class="preview-label">SCHOOL OVERVIEW</span><span class="preview-dots">•••</span></div>
            <p class="preview-greeting">A clearer view of today</p>
            <div class="preview-stat-grid"><div><strong>Learning</strong><span>Assessments & results</span></div><div><strong>Students</strong><span>Records & enrollment</span></div></div>
            <div class="preview-progress"><span><i></i></span><b>Connected workflows</b><small>Across your school community</small></div>
          </article>
          <article class="floating-card attendance-float"><span class="float-icon teal">✓</span><span><b>Attendance</b><small>Clear daily records</small></span></article>
          <article class="floating-card learning-float"><span class="float-icon violet">↗</span><span><b>Learning progress</b><small>Results when published</small></span></article>
          <span class="sparkle sparkle-a">✳</span><span class="sparkle sparkle-b">✦</span>
        </div>
      </section>

      <section class="platform-section" id="platform" aria-labelledby="platform-title">
        <div class="section-intro"><p class="eyebrow">A practical platform for school life</p><h2 id="platform-title">The work behind every good school day, in one place.</h2><p>Bring essential school workflows together while keeping access appropriate to each role.</p></div>
        <div class="feature-grid">
          <article class="feature-card feature-blue"><span class="feature-icon">01</span><h3>Student journeys</h3><p>Support registration, enrollment, promotion, transfers, and protected student records.</p><a routerLink="/login" aria-label="Sign in to student services">Explore student services <span>→</span></a></article>
          <article class="feature-card feature-green"><span class="feature-icon">02</span><h3>Teaching & learning</h3><p>Connect attendance, assessments, assignments, schedules, and published results.</p><a routerLink="/login" aria-label="Sign in to teaching and learning">Explore learning tools <span>→</span></a></article>
          <article class="feature-card feature-amber"><span class="feature-icon">03</span><h3>School operations</h3><p>Help authorized staff review records, communicate clearly, and follow school workflows.</p><a routerLink="/login" aria-label="Sign in to school operations">Explore school tools <span>→</span></a></article>
          <article class="feature-card feature-violet"><span class="feature-icon">04</span><h3>Regional insight</h3><p>Provide scoped, aggregate reporting with explicit period and subject mappings.</p><a routerLink="/login" aria-label="Sign in to reporting">Explore reporting <span>→</span></a></article>
        </div>
      </section>

      <section class="community-section" id="community">
        <div><p class="eyebrow">Built around people</p><h2>One system. Different views for the people who make learning happen.</h2><p>Each account sees tools and records aligned with its role and authorized school or regional scope.</p></div>
        <div class="role-grid" aria-label="EMS user roles"><span>Teachers</span><span>Record Officers</span><span>Directors</span><span>Students</span><span>Parents</span><span>Education Officers</span><span>System Admin</span></div>
      </section>

      <section class="closing-cta"><div><p class="eyebrow">Ready to continue?</p><h2>Your school workspace is one sign-in away.</h2><p>Use the account provided by your school or authorized administrator.</p></div><a class="button light" routerLink="/login">Go to sign in <span aria-hidden="true">→</span></a></section>

      <footer class="site-footer"><a class="footer-brand" routerLink="/home"><span class="brand-mark" aria-hidden="true"><img src="images/ems-logo.png" alt="" width="106" height="66" /></span><strong>EMS</strong></a><span>Education Management System</span><a routerLink="/login">Sign in</a></footer>
    </main>
  `,
  styleUrl: './landing-page.component.scss',
})
export class LandingPageComponent {}
