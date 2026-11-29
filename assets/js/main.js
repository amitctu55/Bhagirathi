/**
 * Bhagirathi Enterprises — Main Public Site JS
 * Handles: Navbar scroll, counters, scroll animations, 
 *          gallery, lightbox, project filter, AJAX forms
 */

'use strict';

/* ============================================================
   NAVBAR SCROLL EFFECT
   ============================================================ */
(function () {
  const nav = document.getElementById('mainNav');
  if (!nav) return;

  const handleScroll = () => {
    nav.classList.toggle('scrolled', window.scrollY > 60);
  };

  window.addEventListener('scroll', handleScroll, { passive: true });
  handleScroll(); // Run on load
})();

/* ============================================================
   ACTIVE NAV LINK ON SCROLL
   ============================================================ */
(function () {
  const sections = document.querySelectorAll('section[id]');
  const navLinks = document.querySelectorAll('.navbar-nav .nav-link[href^="#"]');
  if (!sections.length || !navLinks.length) return;

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        navLinks.forEach(link => {
          link.classList.toggle('active', link.getAttribute('href') === '#' + entry.target.id);
        });
      }
    });
  }, { threshold: 0.4 });

  sections.forEach(s => observer.observe(s));
})();

/* ============================================================
   ANIMATED COUNTERS
   ============================================================ */
(function () {
  const counters = document.querySelectorAll('[data-counter]');
  if (!counters.length) return;

  const easeOut = t => 1 - Math.pow(1 - t, 3);

  const animateCounter = (el) => {
    const target  = parseInt(el.dataset.counter, 10);
    const suffix  = el.dataset.suffix  || '';
    const prefix  = el.dataset.prefix  || '';
    const duration = 2000;
    const start   = performance.now();

    const tick = (now) => {
      const elapsed  = now - start;
      const progress = Math.min(elapsed / duration, 1);
      const value    = Math.round(easeOut(progress) * target);
      el.textContent = prefix + value.toLocaleString('en-IN') + suffix;
      if (progress < 1) requestAnimationFrame(tick);
    };

    requestAnimationFrame(tick);
  };

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        animateCounter(entry.target);
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.5 });

  counters.forEach(el => observer.observe(el));
})();

/* ============================================================
   SCROLL ANIMATIONS (AOS-lite)
   ============================================================ */
(function () {
  const els = document.querySelectorAll('[data-aos]');
  if (!els.length) return;

  const delays = {
    '0':   '0ms', '100': '100ms', '200': '200ms',
    '300': '300ms','400':'400ms', '500': '500ms',
  };

  // Assign transition-delay from data-aos-delay
  els.forEach(el => {
    const delay = el.dataset.aosDelay;
    if (delay) el.style.transitionDelay = delays[delay] || delay + 'ms';
  });

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add('aos-animate');
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

  els.forEach(el => observer.observe(el));
})();

/* ============================================================
   PROJECT FILTER TABS
   ============================================================ */
(function () {
  const tabs    = document.querySelectorAll('.filter-tab');
  const cards   = document.querySelectorAll('.project-card-wrap');
  if (!tabs.length) return;

  tabs.forEach(tab => {
    tab.addEventListener('click', () => {
      tabs.forEach(t => t.classList.remove('active'));
      tab.classList.add('active');

      const filter = tab.dataset.filter;
      cards.forEach(card => {
        const show = filter === 'all' || card.dataset.status === filter;
        card.style.display = show ? '' : 'none';
        // Animate in
        if (show) {
          card.style.animation = 'fadeIn .35s ease';
        }
      });
    });
  });
})();

/* ============================================================
   GALLERY TABS + LIGHTBOX
   ============================================================ */
(function () {
  // Gallery tabs
  const galleryTabs  = document.querySelectorAll('.gallery-tab');
  const galleryItems = document.querySelectorAll('.masonry-item');

  galleryTabs.forEach(tab => {
    tab.addEventListener('click', () => {
      galleryTabs.forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      const cat = tab.dataset.cat;
      galleryItems.forEach(item => {
        item.style.display = (cat === 'all' || item.dataset.cat === cat) ? '' : 'none';
      });
    });
  });

  // Lightbox
  const lightboxModal = document.getElementById('lightboxModal');
  const lightboxImg   = document.getElementById('lightbox-img');
  const lightboxCap   = document.getElementById('lightbox-caption');
  if (!lightboxModal) return;

  let currentIndex = 0;
  let visibleItems = [];

  const openLightbox = (index) => {
    visibleItems = [...document.querySelectorAll('.masonry-item:not([style*="display: none"])')];
    currentIndex = index;
    updateLightbox();
    new bootstrap.Modal(lightboxModal).show();
  };

  const updateLightbox = () => {
    const item = visibleItems[currentIndex];
    if (!item) return;
    const img = item.querySelector('img');
    lightboxImg.src = img ? img.src : '';
    lightboxImg.alt = img ? img.alt : '';
    if (lightboxCap) lightboxCap.textContent = item.querySelector('.masonry-caption')?.textContent || '';
  };

  galleryItems.forEach((item, i) => {
    item.addEventListener('click', () => openLightbox(i));
  });

  document.getElementById('lightbox-prev')?.addEventListener('click', () => {
    currentIndex = (currentIndex - 1 + visibleItems.length) % visibleItems.length;
    updateLightbox();
  });

  document.getElementById('lightbox-next')?.addEventListener('click', () => {
    currentIndex = (currentIndex + 1) % visibleItems.length;
    updateLightbox();
  });

  // Keyboard nav
  document.addEventListener('keydown', (e) => {
    if (!lightboxModal.classList.contains('show')) return;
    if (e.key === 'ArrowLeft')  { currentIndex = (currentIndex - 1 + visibleItems.length) % visibleItems.length; updateLightbox(); }
    if (e.key === 'ArrowRight') { currentIndex = (currentIndex + 1) % visibleItems.length; updateLightbox(); }
  });
})();

/* ============================================================
   INQUIRY BUTTON — Pre-fill service in contact form
   ============================================================ */
(function () {
  const inquireBtns = document.querySelectorAll('[data-service]');
  const serviceSelect = document.getElementById('contact-service');
  if (!inquireBtns.length || !serviceSelect) return;

  inquireBtns.forEach(btn => {
    btn.addEventListener('click', (e) => {
      const service = btn.dataset.service;
      // Find matching option
      for (let opt of serviceSelect.options) {
        if (opt.value === service || opt.text.toLowerCase().includes(service.toLowerCase())) {
          opt.selected = true;
          break;
        }
      }
      // Scroll to contact
      document.getElementById('contact')?.scrollIntoView({ behavior: 'smooth' });
    });
  });
})();

/* ============================================================
   AJAX CONTACT FORM
   ============================================================ */
(function () {
  const handleForm = (formId, endpoint) => {
    const form = document.getElementById(formId);
    if (!form) return;

    const btn      = form.querySelector('[type="submit"]');
    const toast    = document.getElementById('contact-toast');

    const showToast = (msg, success) => {
      const el = toast || document.createElement('div');
      el.textContent = msg;
      el.className = `toast-brand position-fixed bottom-0 start-50 translate-middle-x mb-4 p-3 px-4 rounded-3 text-white fw-semibold ${success ? 'bg-success' : 'bg-danger'}`;
      el.style.zIndex = 9999;
      if (!toast) document.body.appendChild(el);
      el.style.display = 'block';
      setTimeout(() => { el.style.display = 'none'; }, 4000);
    };

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending…';

      try {
        const res  = await fetch(endpoint, { method: 'POST', body: new FormData(form) });
        const data = await res.json();

        if (data.status === 'success') {
          showToast('✓ ' + data.message, true);
          form.reset();
          // Close modal if inside one
          const modal = form.closest('.modal');
          if (modal) bootstrap.Modal.getInstance(modal)?.hide();
        } else {
          const errors = data.errors ? Object.values(data.errors).join(' | ') : data.message;
          showToast('✗ ' + errors, false);
        }
      } catch (err) {
        showToast('✗ Network error. Please try again.', false);
      } finally {
        btn.disabled = false;
        btn.innerHTML = btn.dataset.label || 'Send Message';
      }
    });
  };

  handleForm('contact-form',    'contact-handler.php');
  handleForm('quote-modal-form','contact-handler.php');
})();

/* ============================================================
   SMOOTH SCROLL for anchor links
   ============================================================ */
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
  anchor.addEventListener('click', function (e) {
    const target = document.querySelector(this.getAttribute('href'));
    if (!target) return;
    e.preventDefault();
    const offset = 75; // navbar height
    window.scrollTo({ top: target.offsetTop - offset, behavior: 'smooth' });
    // Close mobile nav if open
    const collapse = document.querySelector('.navbar-collapse.show');
    if (collapse) bootstrap.Collapse.getInstance(collapse)?.hide();
  });
});

/* ============================================================
   FADE-IN KEYFRAME (injected)
   ============================================================ */
const style = document.createElement('style');
style.textContent = `
  @keyframes fadeIn {
    from { opacity:0; transform:translateY(12px); }
    to   { opacity:1; transform:translateY(0); }
  }
`;
document.head.appendChild(style);

