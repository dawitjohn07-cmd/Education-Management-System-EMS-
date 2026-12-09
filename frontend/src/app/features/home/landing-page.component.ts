import { AfterViewInit, Component, ElementRef, HostListener, OnDestroy, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';

interface HeroWord {
  text: string;
  index: number;
  accent?: boolean;
}

@Component({
  selector: 'app-landing-page',
  standalone: true,
  imports: [RouterLink],
  template: `
    <a class="skip" href="#main-content" (click)="skipToMain($event)">Skip to content</a>
    <div class="bar" aria-hidden="true" [style.--p]="scrollProgress()"></div>

    <div class="landing">
      <div class="aurora" aria-hidden="true">
        <i></i><i></i><i></i>
        <b [style.--gx]="auroraX()" [style.--gy]="auroraY()"></b>
      </div>

      <header class="site-header" [class.sc]="isScrolled()">
        <a class="brand" routerLink="/home" aria-label="EMS home">
          <span class="brand-mark" aria-hidden="true"><img src="images/ems-logo.svg" alt="" width="38" height="36" /></span>
          <span><strong>EMS</strong><small>Education Management System</small></span>
        </a>
        <nav aria-label="Main navigation">
          <a href="#platform" (click)="scrollToSection($event, 'platform')">Platform</a>
          <a href="#community" (click)="scrollToSection($event, 'community')">Who it serves</a>
          <a
            class="btn green"
            routerLink="/login"
            (pointermove)="onButtonMove($event)"
            (pointerleave)="onButtonLeave($event)"
            (pointerdown)="onButtonRipple($event)"
          >Sign in <span class="arr" aria-hidden="true">→</span></a>
        </nav>
      </header>

      <main id="main-content" tabindex="-1">
        <section class="hero" aria-labelledby="hero-title">
          <div>
            <p class="eyebrow fade" style="--d:.1s"><span class="dot"></span> One connected school community</p>
            <h1 class="big" id="hero-title" aria-label="Better school days start with clearer connections.">
              <span aria-hidden="true">
                @for (word of heroWords; track word.index) {
                  @if (word.accent) {
                    <span class="accent"><span class="w"><i [style.--i]="word.index">{{ word.text }}</i></span></span>@if (!$last) { {{ ' ' }} }
                  } @else {
                    <span class="w"><i [style.--i]="word.index">{{ word.text }}</i></span>@if (!$last) { {{ ' ' }} }
                  }
                }
              </span>
            </h1>
            <p class="lead fade" style="--d:.9s">Keep learning, student records, and school operations moving together—with the right information in the right hands.</p>
            <div class="actions fade" style="--d:1.1s">
              <a
                class="btn gold pulse"
                routerLink="/login"
                (pointermove)="onButtonMove($event)"
                (pointerleave)="onButtonLeave($event)"
                (pointerdown)="onButtonRipple($event)"
              >Sign in to your workspace <span class="arr" aria-hidden="true">→</span></a>
              <a class="tlink" href="#platform" (click)="scrollToSection($event, 'platform')">Explore the platform <span aria-hidden="true">↓</span></a>
            </div>
            <div class="trust fade" style="--d:1.3s"><b aria-hidden="true">✓</b><span>Role-based access keeps school information scoped to your responsibilities.</span></div>
          </div>

          <div
            class="art"
            role="img"
            aria-label="Illustration of a school with a clock tower and flag, students walking in, and notes on attendance and learning progress"
            (pointermove)="onHeroArtMove($event)"
            (pointerleave)="onHeroArtLeave()"
          >
            <div class="orbit o1"><span class="chip" aria-hidden="true">✦</span></div>
            <div class="orbit o2"><span class="chip" aria-hidden="true">✳</span></div>
            <div class="scene" [style.--rx]="tiltRx()" [style.--ry]="tiltRy()">
              <svg viewBox="0 0 400 480" aria-hidden="true">
                <defs>
                  <linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#BDE7D5" />
                    <stop offset=".7" stop-color="#FFF3D6" />
                  </linearGradient>
                </defs>
                <rect width="400" height="480" fill="url(#sky)" />
                <circle class="rays" cx="310" cy="110" r="44" fill="none" stroke="#F6B93B" stroke-width="6" stroke-dasharray="3 13" stroke-linecap="round" />
                <circle cx="310" cy="110" r="30" fill="#F6B93B" />
                <g class="cl" style="animation-duration:70s;animation-delay:-20s">
                  <path d="M0 40a14 14 0 0 1 14-14 18 18 0 0 1 34 4 12 12 0 0 1 2 24H14A12 12 0 0 1 0 40Z" fill="#fff" opacity=".92" />
                </g>
                <g class="cl cl-alt" style="animation-duration:95s;animation-delay:-60s" transform="translate(0 70) scale(.7)">
                  <path d="M0 40a14 14 0 0 1 14-14 18 18 0 0 1 34 4 12 12 0 0 1 2 24H14A12 12 0 0 1 0 40Z" fill="#fff" opacity=".8" />
                </g>
                <g class="bird" fill="none" stroke="#0A5443" stroke-width="2" stroke-linecap="round">
                  <path d="M0 0q5-7 10 0q5-7 10 0" />
                  <path d="M26 10q4-5 8 0q4-5 8 0" />
                </g>
                <path d="M0 372Q100 332 200 366T400 352V480H0Z" fill="#9ED8C0" />
                <rect x="178" y="150" width="44" height="52" fill="#FFFDF5" />
                <polygon points="170,150 200,122 230,150" fill="#F6B93B" />
                <line x1="200" y1="122" x2="200" y2="92" stroke="#073D31" stroke-width="2" />
                <g class="flag" style="transform-origin:200px 98px">
                  <rect x="200" y="92" width="26" height="5" fill="#16A07C" />
                  <rect x="200" y="97" width="26" height="5" fill="#F6B93B" />
                  <rect x="200" y="102" width="26" height="5" fill="#B4283A" />
                </g>
                <circle cx="200" cy="174" r="13" fill="#fff" stroke="#0A5443" stroke-width="3" />
                <line class="hand" x1="200" y1="174" x2="200" y2="165" stroke="#0A5443" stroke-width="2" stroke-linecap="round" />
                <line x1="200" y1="174" x2="206" y2="176" stroke="#0A5443" stroke-width="2" stroke-linecap="round" />
                <rect x="34" y="296" width="332" height="108" fill="#FFF8E8" />
                <rect x="28" y="288" width="344" height="12" rx="3" fill="#0A5443" />
                <rect x="136" y="236" width="128" height="168" fill="#FFFDF5" />
                <polygon points="126,238 200,192 274,238" fill="#0A5443" />
                <polygon points="146,236 200,203 254,236" fill="#0E7A5F" />
                <circle cx="200" cy="224" r="7" fill="#F6B93B" />
                <g>
                  <rect class="wn" style="--k:0" x="54" y="326" width="24" height="30" rx="3" />
                  <rect class="wn" style="--k:1" x="90" y="326" width="24" height="30" rx="3" />
                  <rect class="wn" style="--k:2" x="286" y="326" width="24" height="30" rx="3" />
                  <rect class="wn" style="--k:3" x="322" y="326" width="24" height="30" rx="3" />
                  <rect class="wn" style="--k:4" x="152" y="264" width="24" height="30" rx="3" />
                  <rect class="wn" style="--k:5" x="224" y="264" width="24" height="30" rx="3" />
                  <rect class="wn" style="--k:6" x="54" y="350" width="24" height="30" rx="3" />
                  <rect class="wn" style="--k:7" x="322" y="350" width="24" height="30" rx="3" />
                </g>
                <path d="M184 404V366a16 16 0 0 1 32 0V404Z" fill="#073D31" />
                <rect x="174" y="400" width="52" height="7" fill="#D9CFB5" />
                <path d="M0 412Q200 380 400 410V480H0Z" fill="#0E7A5F" />
                <path d="M168 406H232L300 480H100Z" fill="#F4C867" />
                <g class="sway" style="transform-origin:40px 404px">
                  <rect x="37" y="372" width="6" height="34" fill="#5B3F2A" />
                  <circle cx="40" cy="350" r="27" fill="#16A07C" />
                  <circle cx="28" cy="362" r="17" fill="#0E7A5F" />
                  <circle cx="53" cy="358" r="15" fill="#2DB48E" />
                </g>
                <g class="sway" style="transform-origin:362px 404px">
                  <rect x="359" y="372" width="6" height="34" fill="#5B3F2A" />
                  <circle cx="362" cy="350" r="27" fill="#16A07C" />
                  <circle cx="350" cy="362" r="17" fill="#0E7A5F" />
                  <circle cx="375" cy="358" r="15" fill="#2DB48E" />
                </g>
                <g transform="translate(0 446)">
                  <g class="kid" style="animation-delay:-2s;animation-duration:24s">
                    <g class="bb">
                      <rect x="-5" y="-18" width="10" height="14" rx="4" fill="#B4283A" />
                      <circle cy="-24" r="5" fill="#8A5A3C" />
                      <rect x="-7" y="-16" width="4" height="9" rx="2" fill="#F6B93B" />
                    </g>
                    <rect x="-4" y="-5" width="3" height="5" fill="#073D31" />
                    <rect x="1" y="-5" width="3" height="5" fill="#073D31" />
                  </g>
                </g>
                <g transform="translate(0 462)">
                  <g class="kid" style="animation-delay:-11s;animation-duration:30s">
                    <g class="bb">
                      <rect x="-5" y="-18" width="10" height="14" rx="4" fill="#1D5FB0" />
                      <circle cy="-24" r="5" fill="#8A5A3C" />
                      <rect x="-7" y="-16" width="4" height="9" rx="2" fill="#F6B93B" />
                    </g>
                    <rect x="-4" y="-5" width="3" height="5" fill="#073D31" />
                    <rect x="1" y="-5" width="3" height="5" fill="#073D31" />
                  </g>
                </g>
                <g transform="translate(0 452)">
                  <g class="kid" style="animation-delay:-17s;animation-duration:36s">
                    <g class="bb">
                      <rect x="-5" y="-18" width="10" height="14" rx="4" fill="#F4F1E6" />
                      <circle cy="-24" r="5" fill="#8A5A3C" />
                      <rect x="-7" y="-16" width="4" height="9" rx="2" fill="#F6B93B" />
                    </g>
                    <rect x="-4" y="-5" width="3" height="5" fill="#073D31" />
                    <rect x="1" y="-5" width="3" height="5" fill="#073D31" />
                  </g>
                </g>
              </svg>
            </div>
            <article class="float f1"><span class="fi">✓</span><span><b>Attendance</b><small>Clear daily records</small></span></article>
            <article class="float f2"><span class="fi">↗</span><span><b>Learning progress</b><small>Results when published</small></span></article>
          </div>
        </section>

        <div class="marq" aria-hidden="true">
          <div class="mt">
            @for (role of marqueeRoles; track $index) {
              <span>{{ role }}</span>
            }
          </div>
        </div>

        <section class="platform" id="platform" aria-labelledby="platform-title">
          <div class="intro rv">
            <p class="eyebrow">A practical platform for school life</p>
            <h2 class="t" id="platform-title">The work behind every good school day, in one place.</h2>
            <p>Bring essential school workflows together while keeping access appropriate to each role.</p>
          </div>
          <div class="feats">
            <article class="fc rv" style="--d:0s" (pointermove)="onCardMove($event)" (pointerleave)="onCardLeave($event)">
              <span class="fn">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                  <circle cx="9" cy="7" r="4" />
                  <path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8" />
                </svg>
              </span>
              <h3>Student journeys</h3>
              <p>Support registration, enrollment, promotion, transfers, and protected student records.</p>
              <a routerLink="/login" aria-label="Sign in to student services">Explore student services <span>→</span></a>
            </article>

            <article class="fc g rv" style="--d:.1s" (pointermove)="onCardMove($event)" (pointerleave)="onCardLeave($event)">
              <span class="fn">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2zM22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z" />
                </svg>
              </span>
              <h3>Teaching &amp; learning</h3>
              <p>Connect attendance, assessments, assignments, schedules, and published results.</p>
              <a routerLink="/login" aria-label="Sign in to teaching and learning">Explore learning tools <span>→</span></a>
            </article>

            <article class="fc a rv" style="--d:.2s" (pointermove)="onCardMove($event)" (pointerleave)="onCardLeave($event)">
              <span class="fn">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <rect x="3" y="7" width="18" height="13" rx="2" />
                  <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18" />
                </svg>
              </span>
              <h3>School operations</h3>
              <p>Help authorized staff review records, communicate clearly, and follow school workflows.</p>
              <a routerLink="/login" aria-label="Sign in to school operations">Explore school tools <span>→</span></a>
            </article>

            <article class="fc b rv" style="--d:.3s" (pointermove)="onCardMove($event)" (pointerleave)="onCardLeave($event)">
              <span class="fn">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M3 3v18h18" />
                  <path d="M7 15l4-4 3 3 5-6" />
                </svg>
              </span>
              <h3>Regional insight</h3>
              <p>Provide scoped, aggregate reporting with explicit period and subject mappings.</p>
              <a routerLink="/login" aria-label="Sign in to reporting">Explore reporting <span>→</span></a>
            </article>
          </div>
        </section>

        <section class="community" id="community" aria-labelledby="comm-title">
          <div class="rv">
            <p class="eyebrow">Built around people</p>
            <h2 class="t" id="comm-title">One system. Different views for the people who make learning happen.</h2>
            <p>Each account sees tools and records aligned with its role and authorized school or regional scope.</p>
          </div>
          <ul class="roles" aria-label="EMS user roles">
            @for (role of roles; track role; let idx = $index) {
              <li class="rv" [style.--d]="(idx * 0.06) + 's'">{{ role }}</li>
            }
          </ul>
        </section>

        <section class="cta rv" aria-labelledby="cta-title">
          <div>
            <p class="eyebrow">Ready to continue?</p>
            <h2 id="cta-title">Your school workspace is one sign-in away.</h2>
            <p>Use the account provided by your school or authorized administrator.</p>
          </div>
          <a
            class="btn gold"
            routerLink="/login"
            (pointermove)="onButtonMove($event)"
            (pointerleave)="onButtonLeave($event)"
            (pointerdown)="onButtonRipple($event)"
          >Go to sign in <span class="arr" aria-hidden="true">→</span></a>
        </section>
      </main>

      <footer class="sf">
        <a class="brand" routerLink="/home" aria-label="EMS home">
          <span class="brand-mark sm" aria-hidden="true"><img src="images/ems-logo.svg" alt="" width="28" height="26" /></span>
          <strong>EMS</strong>
        </a>
        <span>Education Management System</span>
        <a routerLink="/login">Sign in</a>
      </footer>
    </div>
  `,
  styleUrl: './landing-page.component.scss',
})
export class LandingPageComponent implements AfterViewInit, OnDestroy {
  private readonly host = inject(ElementRef<HTMLElement>);
  private observer: IntersectionObserver | null = null;
  private scrollPending = false;
  private readonly reducedMotion = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  private readonly canHover = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
    && window.matchMedia('(hover: hover)').matches;

  readonly scrollProgress = signal(0);
  readonly isScrolled = signal(false);
  readonly auroraX = signal('60vw');
  readonly auroraY = signal('25vh');
  readonly tiltRx = signal('0deg');
  readonly tiltRy = signal('0deg');

  readonly heroWords: HeroWord[] = [
    { text: 'Better', index: 0 },
    { text: 'school', index: 1 },
    { text: 'days', index: 2 },
    { text: 'start', index: 3 },
    { text: 'with', index: 4 },
    { text: 'clearer', index: 5, accent: true },
    { text: 'connections.', index: 6, accent: true },
  ];

  readonly roles = [
    'Teachers',
    'Record Officers',
    'Directors',
    'Students',
    'Parents',
    'Education Officers',
    'System Admin',
  ];

  readonly marqueeRoles = [...this.roles, ...this.roles];

  ngAfterViewInit(): void {
    const revealEls = Array.from(this.host.nativeElement.querySelectorAll('.rv')) as HTMLElement[];
    if (typeof IntersectionObserver !== 'undefined' && !this.reducedMotion) {
      this.observer = new IntersectionObserver(
        (entries) => {
          for (const entry of entries) {
            if (entry.isIntersecting) {
              const el = entry.target as HTMLElement;
              el.classList.add('in');
              window.setTimeout(() => el.classList.add('done'), 1400);
              this.observer?.unobserve(el);
            }
          }
        },
        { threshold: 0.15 },
      );
      for (const el of revealEls) {
        this.observer.observe(el);
      }
    } else {
      for (const el of revealEls) {
        el.classList.add('in', 'done');
      }
    }
  }

  ngOnDestroy(): void {
    this.observer?.disconnect();
  }

  @HostListener('window:scroll')
  onWindowScroll(): void {
    if (this.scrollPending || typeof window === 'undefined') return;
    this.scrollPending = true;
    window.requestAnimationFrame(() => {
      this.scrollPending = false;
      const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      this.scrollProgress.set(Math.min(1, Math.max(0, window.scrollY / maxScroll)));
      this.isScrolled.set(window.scrollY > 20);
    });
  }

  @HostListener('window:pointermove', ['$event'])
  onWindowPointerMove(event: PointerEvent): void {
    if (!this.canHover || this.reducedMotion) return;
    this.auroraX.set(`${event.clientX}px`);
    this.auroraY.set(`${event.clientY}px`);
  }

  skipToMain(event: Event): void {
    event.preventDefault();
    const target = this.host.nativeElement.querySelector('#main-content') as HTMLElement | null;
    target?.focus({ preventScroll: true });
  }

  scrollToSection(event: Event, id: string): void {
    event.preventDefault();
    const target = this.host.nativeElement.querySelector(`#${id}`) as HTMLElement | null;
    target?.scrollIntoView({ behavior: this.reducedMotion ? 'auto' : 'smooth' });
  }

  onHeroArtMove(event: PointerEvent): void {
    if (!this.canHover || this.reducedMotion) return;
    const el = event.currentTarget as HTMLElement;
    const r = el.getBoundingClientRect();
    const x = (event.clientX - r.left) / r.width - 0.5;
    const y = (event.clientY - r.top) / r.height - 0.5;
    this.tiltRy.set(`${x * 10}deg`);
    this.tiltRx.set(`${-y * 10}deg`);
  }

  onHeroArtLeave(): void {
    this.tiltRx.set('0deg');
    this.tiltRy.set('0deg');
  }

  onCardMove(event: PointerEvent): void {
    const card = event.currentTarget as HTMLElement;
    const r = card.getBoundingClientRect();
    card.style.setProperty('--mx', `${event.clientX - r.left}px`);
    card.style.setProperty('--my', `${event.clientY - r.top}px`);
    if (this.canHover && !this.reducedMotion) {
      card.style.setProperty('--ty', `${((event.clientX - r.left) / r.width - 0.5) * 7}deg`);
      card.style.setProperty('--tx', `${-((event.clientY - r.top) / r.height - 0.5) * 7}deg`);
    }
  }

  onCardLeave(event: PointerEvent): void {
    const card = event.currentTarget as HTMLElement;
    card.style.setProperty('--tx', '0deg');
    card.style.setProperty('--ty', '0deg');
  }

  onButtonMove(event: PointerEvent): void {
    if (!this.canHover || this.reducedMotion) return;
    const btn = event.currentTarget as HTMLElement;
    const r = btn.getBoundingClientRect();
    btn.style.setProperty('--bx', `${(event.clientX - r.left - r.width / 2) * 0.18}px`);
    btn.style.setProperty('--by', `${(event.clientY - r.top - r.height / 2) * 0.28}px`);
  }

  onButtonLeave(event: PointerEvent): void {
    const btn = event.currentTarget as HTMLElement;
    btn.style.setProperty('--bx', '0px');
    btn.style.setProperty('--by', '0px');
  }

  onButtonRipple(event: PointerEvent): void {
    if (this.reducedMotion) return;
    const btn = event.currentTarget as HTMLElement;
    const r = btn.getBoundingClientRect();
    const d = Math.max(r.width, r.height) * 2.2;
    const s = document.createElement('span');
    s.className = 'rp';
    s.style.cssText = `width:${d}px;height:${d}px;left:${event.clientX - r.left - d / 2}px;top:${event.clientY - r.top - d / 2}px`;
    btn.append(s);
    window.setTimeout(() => s.remove(), 700);
  }
}
