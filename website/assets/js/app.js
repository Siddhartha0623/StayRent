document.addEventListener('DOMContentLoaded', function() {

  // ===== THEME TOGGLE =====
  var themeToggle = document.getElementById('themeToggle');
  var htmlEl = document.documentElement;

  function setTheme(theme) {
    if (theme === 'dark') {
      htmlEl.setAttribute('data-theme', 'dark');
    } else {
      htmlEl.removeAttribute('data-theme');
    }
    localStorage.setItem('theme', theme);
  }

  (function loadTheme() {
    var saved = localStorage.getItem('theme');
    if (saved === 'dark') {
      htmlEl.setAttribute('data-theme', 'dark');
    }
  })();

  if (themeToggle) {
    themeToggle.addEventListener('click', function() {
      var current = htmlEl.getAttribute('data-theme');
      setTheme(current === 'dark' ? 'light' : 'dark');
    });
  }

  // ===== PAGE INTRO ANIMATION =====
  var pageIntro = document.getElementById('pageIntro');
  var introSkip = document.getElementById('introSkip');
  var prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  if (pageIntro) {
    if (prefersReducedMotion || sessionStorage.getItem('sr_intro_done')) {
      pageIntro.style.display = 'none';
    } else {
      document.body.style.overflow = 'hidden';
      function dismissIntro() {
        if (pageIntro.classList.contains('done')) return;
        pageIntro.classList.add('done');
        sessionStorage.setItem('sr_intro_done', '1');
        document.body.style.overflow = '';
      }
      pageIntro.addEventListener('click', dismissIntro);
      if (introSkip) introSkip.addEventListener('click', function(e) { e.stopPropagation(); dismissIntro(); });
      setTimeout(dismissIntro, 2400);
    }
  }

  // ===== BODY LOADED CLASS =====
  document.body.classList.add('theme-loaded');

  // ===== NAVBAR SCROLL BEHAVIOR =====
  var navbar = document.querySelector('.navbar');
  var backToTop = document.getElementById('backToTop');

  function handleScroll() {
    var scrollY = window.scrollY || window.pageYOffset;

    if (navbar) {
      if (scrollY > 50) {
        navbar.classList.add('scrolled');
      } else {
        navbar.classList.remove('scrolled');
      }
    }

    if (backToTop) {
      if (scrollY > 400) {
        backToTop.classList.add('visible');
      } else {
        backToTop.classList.remove('visible');
      }
    }
  }

  window.addEventListener('scroll', handleScroll);
  handleScroll();

  if (backToTop) {
    backToTop.addEventListener('click', function() {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }

  // ===== ACTIVE NAV LINK TRACKING =====
  var sections = document.querySelectorAll('section[id]');

  function updateActiveLink() {
    var scrollY = (window.scrollY || window.pageYOffset) + 120;
    sections.forEach(function(section) {
      var top = section.offsetTop;
      var height = section.offsetHeight;
      var id = section.getAttribute('id');
      var link = document.querySelector('.navbar-menu a[href="#' + id + '"]');
      if (link) {
        if (scrollY >= top && scrollY < top + height) {
          link.classList.add('active');
        } else {
          link.classList.remove('active');
        }
      }
    });
  }

  window.addEventListener('scroll', updateActiveLink);
  updateActiveLink();

  // ===== MOBILE MENU =====
  var hamburger = document.getElementById('hamburger');
  var navbarMenu = document.getElementById('navMenu');

  function closeMobileMenu() {
    if (hamburger) hamburger.classList.remove('active');
    if (navbarMenu) navbarMenu.classList.remove('open');
  }

  if (hamburger && navbarMenu) {
    hamburger.addEventListener('click', function() {
      hamburger.classList.toggle('active');
      navbarMenu.classList.toggle('open');
    });

    var navLinks = navbarMenu.querySelectorAll('a');
    for (var i = 0; i < navLinks.length; i++) {
      navLinks[i].addEventListener('click', function() {
        closeMobileMenu();
      });
    }
  }

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeMobileMenu();
    }
  });

  // ===== SMOOTH SCROLL =====
  var anchorLinks = document.querySelectorAll('a[href^="#"]');

  for (var a = 0; a < anchorLinks.length; a++) {
    anchorLinks[a].addEventListener('click', function(e) {
      var href = this.getAttribute('href');
      if (!href || href === '#') return;
      e.preventDefault();
      var target = document.querySelector(href);
      if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        closeMobileMenu();
      }
    });
  }

  // ===== ROTATING TEXT ANIMATION (HERO) =====
  (function initRotatingText() {
    var rotatingText = document.getElementById('rotatingText');
    if (!rotatingText) return;

    var words = rotatingText.querySelectorAll('.rotating-word');
    if (words.length === 0) return;

    var currentIndex = 0;
    var displayDuration = 3000;
    var transitionDuration = 500;

    function rotateWords() {
      var currentWord = words[currentIndex];
      var nextIndex = (currentIndex + 1) % words.length;
      var nextWord = words[nextIndex];

      // Exit current word
      currentWord.classList.add('exit');
      currentWord.classList.remove('active');

      // After exit transition, show next word
      setTimeout(function() {
        currentWord.classList.remove('exit');
        nextWord.classList.add('active');
        currentIndex = nextIndex;
      }, transitionDuration);
    }

    setInterval(rotateWords, displayDuration);
  })();

  // ===== SCROLL REVEAL ANIMATIONS (IntersectionObserver) =====
  (function initScrollReveal() {
    var revealElements = document.querySelectorAll('.reveal, .reveal-left, .reveal-right, .reveal-scale');
    if (revealElements.length === 0) return;

    if (!('IntersectionObserver' in window)) {
      for (var r = 0; r < revealElements.length; r++) {
        revealElements[r].classList.add('visible');
      }
      return;
    }

    var observer = new IntersectionObserver(function(entries) {
      entries.forEach(function(entry) {
        if (entry.isIntersecting) {
          var el = entry.target;
          var delay = el.getAttribute('data-delay');
          if (delay) {
            el.style.transitionDelay = delay + 'ms';
          }
          el.classList.add('visible');
          observer.unobserve(el);
        }
      });
    }, { threshold: 0.1, rootMargin: '0px 0px -50px 0px' });

    for (var r = 0; r < revealElements.length; r++) {
      observer.observe(revealElements[r]);
    }
  })();

  // ===== JOURNEY PATH SCROLL ANIMATION =====
  (function initJourneyPaths() {
    var journeys = document.querySelectorAll('.journey-path');
    if (journeys.length === 0) return;

    journeys.forEach(function(journey) {
      var nodes = journey.querySelectorAll('.journey-node');
      var fill = journey.querySelector('.journey-line-fill');
      if (!fill || nodes.length === 0) return;

      var observer = new IntersectionObserver(function(entries) {
        entries.forEach(function(entry) {
          if (entry.isIntersecting) {
            var idx = Array.prototype.indexOf.call(nodes, entry.target);
            var activeCount = 0;
            nodes.forEach(function(n, i) {
              if (i <= idx) { n.classList.add('active'); n.classList.add('completed'); activeCount = i + 1; }
            });
            var pct = (activeCount / (nodes.length - 1)) * 100;
            fill.style.width = Math.min(pct, 100) + '%';
          }
        });
      }, { threshold: 0.3 });

      nodes.forEach(function(n) { observer.observe(n); });
    });
  })();

  // ===== COUNTER ANIMATION =====
  (function initCounters() {
    var counters = document.querySelectorAll('.counter');
    if (counters.length === 0) return;

    var countersAnimated = false;
    var statsSection = document.querySelector('.hero-stats');

    function easeOutQuad(t) {
      return 1 - (1 - t) * (1 - t);
    }

    function animateCounters() {
      if (countersAnimated) return;
      countersAnimated = true;

      var duration = 2000;

      counters.forEach(function(counter) {
        var target = parseInt(counter.getAttribute('data-target'), 10);
        var suffix = counter.getAttribute('data-suffix') || '';
        var startTimestamp = null;

        function step(timestamp) {
          if (!startTimestamp) startTimestamp = timestamp;
          var progress = Math.min((timestamp - startTimestamp) / duration, 1);
          var easedProgress = easeOutQuad(progress);
          var current = Math.floor(easedProgress * target);
          counter.textContent = current.toLocaleString('en-IN') + suffix;
          if (progress < 1) {
            requestAnimationFrame(step);
          } else {
            counter.textContent = target.toLocaleString('en-IN') + suffix;
          }
        }

        requestAnimationFrame(step);
      });
    }

    if (statsSection) {
      if ('IntersectionObserver' in window) {
        var counterObserver = new IntersectionObserver(function(entries) {
          entries.forEach(function(entry) {
            if (entry.isIntersecting) {
              animateCounters();
              counterObserver.unobserve(entry.target);
            }
          });
        }, { threshold: 0.5 });
        counterObserver.observe(statsSection);
      } else {
        animateCounters();
      }
    }
  })();

  // ===== HOW IT WORKS TABS =====
  (function initWorkTabs() {
    var workTabs = document.querySelectorAll('.work-tab');
    var workSteps = document.querySelectorAll('.work-steps');
    if (workTabs.length === 0) return;

    for (var t = 0; t < workTabs.length; t++) {
      workTabs[t].addEventListener('click', function() {
        var targetSelector = this.getAttribute('data-target');

        // Remove active from all tabs
        for (var t2 = 0; t2 < workTabs.length; t2++) {
          workTabs[t2].classList.remove('active');
        }
        // Remove active from all step containers
        for (var s = 0; s < workSteps.length; s++) {
          workSteps[s].classList.remove('active');
        }

        this.classList.add('active');

        var targetSteps = document.querySelector(targetSelector);
        if (targetSteps) {
          targetSteps.classList.add('active');
        }
      });
    }
  })();

  // ===== FAQ ACCORDION =====
  (function initFAQ() {
    var faqItems = document.querySelectorAll('.faq-item');
    if (faqItems.length === 0) return;

    for (var f = 0; f < faqItems.length; f++) {
      (function(item) {
        var question = item.querySelector('.faq-question');
        if (!question) return;

        question.addEventListener('click', function() {
          var isActive = item.classList.contains('active');

          // Close all
          for (var i = 0; i < faqItems.length; i++) {
            faqItems[i].classList.remove('active');
          }

          // Toggle clicked
          if (!isActive) {
            item.classList.add('active');
          }
        });
      })(faqItems[f]);
    }
  })();

  // ===== TESTIMONIAL CAROUSEL =====
  (function initTestimonials() {
    var track = document.querySelector('.testimonial-track');
    var slides = track ? track.querySelectorAll('.testimonial-slide') : [];
    var dots = document.querySelectorAll('.slider-dot');
    var prevBtn = document.querySelector('.slider-arrow.prev');
    var nextBtn = document.querySelector('.slider-arrow.next');
    var testimonialSlider = document.querySelector('.testimonial-slider');

    if (!track || slides.length === 0) return;

    var totalSlides = slides.length;
    var currentSlide = 0;
    var autoPlayInterval = null;
    var autoPlayDelay = 5000;

    function goToSlide(index) {
      if (index < 0) {
        index = totalSlides - 1;
      } else if (index >= totalSlides) {
        index = 0;
      }
      currentSlide = index;
      track.style.transform = 'translateX(-' + (currentSlide * 100) + '%)';

      for (var d = 0; d < dots.length; d++) {
        if (d === currentSlide) {
          dots[d].classList.add('active');
        } else {
          dots[d].classList.remove('active');
        }
      }
    }

    function startAutoPlay() {
      stopAutoPlay();
      autoPlayInterval = setInterval(function() {
        goToSlide(currentSlide + 1);
      }, autoPlayDelay);
    }

    function stopAutoPlay() {
      if (autoPlayInterval) {
        clearInterval(autoPlayInterval);
        autoPlayInterval = null;
      }
    }

    // Dot clicks
    for (var d = 0; d < dots.length; d++) {
      (function(index) {
        dots[index].addEventListener('click', function() {
          stopAutoPlay();
          goToSlide(index);
          startAutoPlay();
        });
      })(d);
    }

    // Arrow clicks
    if (prevBtn) {
      prevBtn.addEventListener('click', function() {
        stopAutoPlay();
        goToSlide(currentSlide - 1);
        startAutoPlay();
      });
    }

    if (nextBtn) {
      nextBtn.addEventListener('click', function() {
        stopAutoPlay();
        goToSlide(currentSlide + 1);
        startAutoPlay();
      });
    }

    // Pause on hover
    if (testimonialSlider) {
      testimonialSlider.addEventListener('mouseenter', function() {
        stopAutoPlay();
      });
      testimonialSlider.addEventListener('mouseleave', function() {
        startAutoPlay();
      });
    }

    startAutoPlay();
  })();

  // ===== UTILITY: ESCAPE HTML =====
  function escapeHtml(str) {
    if (!str) return '';
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(String(str)));
    return div.innerHTML;
  }

  // ===== HERO SEARCH: AUTOCOMPLETE, CUSTOM DROPDOWNS, SEARCH =====
  (function initHeroSearch() {
    var locationInput = document.getElementById('locationInput');
    var locationSuggestions = document.getElementById('locationSuggestions');
    var typeTrigger = document.getElementById('typeTrigger');
    var typeDropdown = document.getElementById('typeDropdown');
    var budgetTrigger = document.getElementById('budgetTrigger');
    var budgetDropdown = document.getElementById('budgetDropdown');
    var searchBtn = document.getElementById('searchBtn');
    var searchResults = document.getElementById('searchResults');
    var searchResultsGrid = document.getElementById('searchResultsGrid');
    var searchResultsCount = document.getElementById('searchResultsCount');
    var searchResultsLoading = document.getElementById('searchResultsLoading');
    var searchResultsEmpty = document.getElementById('searchResultsEmpty');
    var searchResultsError = document.getElementById('searchResultsError');
    var searchResultsClose = document.getElementById('searchResultsClose');

    if (!locationInput || !searchBtn) return;

    // State
    var state = {
      location: '',
      typeId: '',
      typeName: 'All Types',
      minRent: 0,
      maxRent: 0,
      budgetLabel: 'Any Budget',
      isSearching: false,
      debounceTimer: null,
      activeSuggestion: -1,
      openDropdown: null
    };

    // ===== CLOSE ALL DROPDOWNS =====
    function closeAllDropdowns() {
      if (locationSuggestions) locationSuggestions.classList.remove('open');
      if (typeDropdown) typeDropdown.classList.remove('open');
      if (budgetDropdown) budgetDropdown.classList.remove('open');
      var searchType = document.querySelector('.search-type');
      var searchBudget = document.querySelector('.search-budget');
      if (searchType) searchType.classList.remove('open');
      if (searchBudget) searchBudget.classList.remove('open');
      if (typeTrigger) typeTrigger.setAttribute('aria-expanded', 'false');
      if (budgetTrigger) budgetTrigger.setAttribute('aria-expanded', 'false');
      if (locationInput) locationInput.setAttribute('aria-expanded', 'false');
      state.openDropdown = null;
      state.activeSuggestion = -1;
    }

    // ===== OUTSIDE CLICK =====
    document.addEventListener('click', function(e) {
      var searchArea = document.querySelector('.hero-search') || document.querySelector('.search-panel');
      if (searchArea && !searchArea.contains(e.target)) {
        closeAllDropdowns();
      }
    });

    // ===== ESCAPE KEY =====
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        closeAllDropdowns();
        if (locationInput) locationInput.blur();
      }
    });

    // ===== LOCATION AUTOCOMPLETE =====
    if (locationInput && locationSuggestions) {
      locationInput.addEventListener('input', function() {
        var query = this.value.trim();
        state.location = query;
        state.activeSuggestion = -1;

        clearTimeout(state.debounceTimer);

        if (query.length < 2) {
          locationSuggestions.classList.remove('open');
          locationSuggestions.innerHTML = '';
          return;
        }

        state.debounceTimer = setTimeout(function() {
          fetchSuggestions(query);
        }, 300);
      });

      locationInput.addEventListener('focus', function() {
        if (locationSuggestions.children.length > 0 && this.value.trim().length >= 2) {
          locationSuggestions.classList.add('open');
          this.setAttribute('aria-expanded', 'true');
        }
      });

      locationInput.addEventListener('keydown', function(e) {
        var items = locationSuggestions.querySelectorAll('.suggestion-item');
        if (!items.length) return;

        if (e.key === 'ArrowDown') {
          e.preventDefault();
          state.activeSuggestion = Math.min(state.activeSuggestion + 1, items.length - 1);
          updateActiveSuggestion(items);
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          state.activeSuggestion = Math.max(state.activeSuggestion - 1, 0);
          updateActiveSuggestion(items);
        } else if (e.key === 'Enter' && state.activeSuggestion >= 0) {
          e.preventDefault();
          items[state.activeSuggestion].click();
        }
      });
    }

    function updateActiveSuggestion(items) {
      for (var i = 0; i < items.length; i++) {
        if (i === state.activeSuggestion) {
          items[i].classList.add('active');
        } else {
          items[i].classList.remove('active');
        }
      }
      if (items[state.activeSuggestion]) {
        items[state.activeSuggestion].scrollIntoView({ block: 'nearest' });
      }
    }

    function fetchSuggestions(query) {
      locationSuggestions.innerHTML = '<div class="autocomplete-loading"><i class="fas fa-spinner fa-spin"></i> Searching...</div>';
      locationSuggestions.classList.add('open');
      if (locationInput) locationInput.setAttribute('aria-expanded', 'true');

      fetch('/api/properties/search.php?q=' + encodeURIComponent(query) + '&per_page=8')
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (!data.success || !data.data || !data.data.items) {
            locationSuggestions.innerHTML = '<div class="autocomplete-empty">No suggestions found</div>';
            return;
          }

          var items = data.data.items;
          var cities = {};
          for (var i = 0; i < items.length; i++) {
            var city = items[i].city;
            if (city && !cities[city]) {
              cities[city] = city;
            }
          }

          var uniqueCities = Object.keys(cities);

          if (uniqueCities.length === 0) {
            locationSuggestions.innerHTML = '<div class="autocomplete-empty">No locations found for "' + escapeHtml(query) + '"</div>';
            return;
          }

          var html = '';
          for (var c = 0; c < uniqueCities.length; c++) {
            html += '<div class="suggestion-item" data-location="' + escapeHtml(uniqueCities[c]) + '" role="option" tabindex="0">';
            html += '<i class="fas fa-map-marker-alt"></i>';
            html += '<div><div class="suggestion-text">' + escapeHtml(uniqueCities[c]) + '</div></div>';
            html += '</div>';
          }

          locationSuggestions.innerHTML = html;

          var suggestionItems = locationSuggestions.querySelectorAll('.suggestion-item');
          for (var s = 0; s < suggestionItems.length; s++) {
            (function(item) {
              item.addEventListener('click', function() {
                var loc = this.getAttribute('data-location');
                locationInput.value = loc;
                state.location = loc;
                locationSuggestions.classList.remove('open');
                locationInput.setAttribute('aria-expanded', 'false');
                state.activeSuggestion = -1;
              });
            })(suggestionItems[s]);
          }
        })
        .catch(function() {
          locationSuggestions.innerHTML = '<div class="autocomplete-empty">Failed to load suggestions</div>';
        });
    }

    // ===== CUSTOM DROPDOWN: PROPERTY TYPE =====
    if (typeTrigger && typeDropdown) {
      typeTrigger.addEventListener('click', function(e) {
        e.stopPropagation();
        var wasOpen = typeDropdown.classList.contains('open');
        closeAllDropdowns();
        if (!wasOpen) {
          typeDropdown.classList.add('open');
          this.setAttribute('aria-expanded', 'true');
          state.openDropdown = 'type';
        }
      });

      var typeItems = typeDropdown.querySelectorAll('.dropdown-item');
      for (var ti = 0; ti < typeItems.length; ti++) {
        (function(item) {
          item.addEventListener('click', function(e) {
            e.stopPropagation();
            var val = this.getAttribute('data-value');
            var label = this.textContent.trim();
            state.typeId = val;
            state.typeName = label;
            typeTrigger.textContent = label;

            var allTypeItems = typeDropdown.querySelectorAll('.dropdown-item');
            for (var d = 0; d < allTypeItems.length; d++) {
              allTypeItems[d].classList.remove('active');
            }
            this.classList.add('active');
            closeAllDropdowns();
          });

          item.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
              e.preventDefault();
              this.click();
            }
          });
        })(typeItems[ti]);
      }
    }

    // ===== CUSTOM DROPDOWN: BUDGET =====
    if (budgetTrigger && budgetDropdown) {
      budgetTrigger.addEventListener('click', function(e) {
        e.stopPropagation();
        var wasOpen = budgetDropdown.classList.contains('open');
        closeAllDropdowns();
        if (!wasOpen) {
          budgetDropdown.classList.add('open');
          this.setAttribute('aria-expanded', 'true');
          state.openDropdown = 'budget';
        }
      });

      var budgetItems = budgetDropdown.querySelectorAll('.dropdown-item');
      for (var bi = 0; bi < budgetItems.length; bi++) {
        (function(item) {
          item.addEventListener('click', function(e) {
            e.stopPropagation();
            var min = parseInt(this.getAttribute('data-min'), 10) || 0;
            var max = parseInt(this.getAttribute('data-max'), 10) || 0;
            var label = this.textContent.trim();
            state.minRent = min;
            state.maxRent = max;
            state.budgetLabel = label;
            budgetTrigger.textContent = label;

            var allBudgetItems = budgetDropdown.querySelectorAll('.dropdown-item');
            for (var d = 0; d < allBudgetItems.length; d++) {
              allBudgetItems[d].classList.remove('active');
            }
            this.classList.add('active');
            closeAllDropdowns();
          });

          item.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
              e.preventDefault();
              this.click();
            }
          });
        })(budgetItems[bi]);
      }
    }

    // ===== SEARCH BUTTON =====
    searchBtn.addEventListener('click', function() {
      performSearch();
    });

    // Enter key on location input triggers search
    locationInput.addEventListener('keydown', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        closeAllDropdowns();
        performSearch();
      }
    });

    function performSearch() {
      if (state.isSearching) return;

      var q = state.location.trim();
      var typeId = state.typeId;
      var minRent = state.minRent;
      var maxRent = state.maxRent;

      // Build API URL
      var params = new URLSearchParams();
      params.set('per_page', '20');

      if (q.length >= 2) {
        params.set('q', q);
      }
      if (typeId) {
        params.set('property_type_id', typeId);
      }
      if (minRent > 0) {
        params.set('min_rent', minRent);
      }
      if (maxRent > 0) {
        params.set('max_rent', maxRent);
      }

      // Show loading state
      state.isSearching = true;
      searchBtn.classList.add('loading');
      searchBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Searching...</span>';

      // Show results section
      if (searchResults) searchResults.style.display = 'block';
      if (searchResultsGrid) searchResultsGrid.innerHTML = '';
      if (searchResultsEmpty) searchResultsEmpty.classList.remove('active');
      if (searchResultsError) searchResultsError.classList.remove('active');
      if (searchResultsLoading) searchResultsLoading.classList.add('active');

      // Scroll to results
      setTimeout(function() {
        if (searchResults) searchResults.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }, 100);

      fetch('/api/properties/search.php?' + params.toString())
        .then(function(res) {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.json();
        })
        .then(function(data) {
          if (searchResultsLoading) searchResultsLoading.classList.remove('active');

          if (!data.success || !data.data) {
            if (searchResultsError) searchResultsError.classList.add('active');
            return;
          }

          var items = data.data.items || [];
          var total = data.data.pagination ? data.data.pagination.total_items : items.length;

          if (items.length === 0) {
            if (searchResultsEmpty) searchResultsEmpty.classList.add('active');
            if (searchResultsCount) searchResultsCount.textContent = 'No properties found';
          } else {
            if (searchResultsCount) {
              searchResultsCount.textContent = total + ' propert' + (total === 1 ? 'y' : 'ies') + ' found';
            }
            renderResults(items);
          }
        })
        .catch(function() {
          if (searchResultsLoading) searchResultsLoading.classList.remove('active');
          if (searchResultsError) searchResultsError.classList.add('active');
        })
        .then(function() {
          state.isSearching = false;
          searchBtn.classList.remove('loading');
          searchBtn.innerHTML = '<i class="fas fa-search"></i> <span>Search</span>';
        });
    }

    function renderResults(items) {
      var html = '';
      for (var i = 0; i < items.length; i++) {
        var p = items[i];

        var imageHtml = p.primary_image
          ? '<img src="' + escapeHtml(p.primary_image) + '" alt="' + escapeHtml(p.title) + '" loading="lazy" onerror="this.style.display=\'none\'">'
          : '<i class="fas fa-home"></i>';

        var badgeHtml = p.is_featured
          ? '<span class="card-badge">Featured</span>'
          : '';

        var tags = [];
        if (p.room_type) tags.push(p.room_type);
        if (p.property_type) tags.push(p.property_type);
        if (p.furnishing_status) tags.push(p.furnishing_status.replace('_', ' '));

        var tagsHtml = '';
        for (var t = 0; t < tags.length; t++) {
          tagsHtml += '<span class="card-tag">' + escapeHtml(tags[t]) + '</span>';
        }

        var ratingHtml = p.average_rating > 0
          ? '<span class="card-tag"><i class="fas fa-star" style="color:#f59e0b;margin-right:3px"></i>' + p.average_rating.toFixed(1) + '</span>'
          : '';

        html += '<div class="search-result-card">';
        html += '  <div class="card-image">' + imageHtml + badgeHtml + '<span class="card-heart"><i class="far fa-heart"></i></span><div class="card-view-details">View Details <i class="fas fa-arrow-right"></i></div></div>';
        html += '  <div class="card-body">';
        html += '    <h4 class="card-title">' + escapeHtml(p.title) + '</h4>';
        html += '    <div class="card-location"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(p.city) + '</div>';
        html += '    <div class="card-meta">' + tagsHtml + ratingHtml + '</div>';
        html += '    <div class="card-price"><strong>&#x20B9;' + Number(p.rent_amount).toLocaleString('en-IN') + '</strong><span>/month</span></div>';
        html += '  </div>';
        html += '</div>';
      }

      if (searchResultsGrid) searchResultsGrid.innerHTML = html;
    }

    // ===== CLOSE RESULTS =====
    if (searchResultsClose) {
      searchResultsClose.addEventListener('click', function() {
        if (searchResults) searchResults.style.display = 'none';
        if (searchResultsGrid) searchResultsGrid.innerHTML = '';
      });
    }
  })();

  // ===== FORM VALIDATION (CONTACT) =====
  (function initContactForm() {
    var contactForm = document.getElementById('contactForm');
    if (!contactForm) return;

    function showError(field, message) {
      var errorEl = field.parentNode.querySelector('.field-error');
      if (errorEl) errorEl.remove();
      field.style.borderColor = '#EF4444';

      var error = document.createElement('span');
      error.className = 'field-error';
      error.style.color = '#EF4444';
      error.style.fontSize = '0.8rem';
      error.style.marginTop = '5px';
      error.style.display = 'block';
      error.textContent = message;
      field.parentNode.appendChild(error);
    }

    function clearError(field) {
      var errorEl = field.parentNode.querySelector('.field-error');
      if (errorEl) errorEl.remove();
      field.style.borderColor = '';
    }

    contactForm.addEventListener('submit', function(e) {
      e.preventDefault();
      var isValid = true;
      var requiredFields = contactForm.querySelectorAll('[required]');

      for (var i = 0; i < requiredFields.length; i++) {
        var field = requiredFields[i];
        clearError(field);

        if (!field.value.trim()) {
          isValid = false;
          showError(field, 'This field is required');
          continue;
        }

        if (field.type === 'email') {
          var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
          if (!emailPattern.test(field.value.trim())) {
            isValid = false;
            showError(field, 'Please enter a valid email');
          }
        }

        if (field.type === 'tel' && field.value.trim()) {
          var phonePattern = /^[0-9]{10,}$/;
          if (!phonePattern.test(field.value.replace(/[\s\-\+]/g, ''))) {
            isValid = false;
            showError(field, 'Please enter a valid phone number');
          }
        }
      }

      if (isValid) {
        var submitBtn = contactForm.querySelector('button[type="submit"]');
        var originalHTML = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
        submitBtn.disabled = true;

        var formData = {
          name: document.getElementById('name').value.trim(),
          email: document.getElementById('email').value.trim(),
          phone: document.getElementById('phone').value.trim(),
          subject: document.getElementById('subject').value,
          message: document.getElementById('message').value.trim()
        };

        fetch('/api/contact.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(formData)
        }).then(function(res) {
          return res.json().then(function(data) {
            return { ok: res.ok, data: data };
          });
        }).then(function(result) {
          if (result.ok) {
            submitBtn.innerHTML = '<i class="fas fa-check"></i> Message Sent!';
            submitBtn.style.background = 'linear-gradient(135deg, #10B981, #059669)';
            contactForm.reset();
          } else {
            var msg = result.data && result.data.message ? result.data.message : 'Something went wrong. Please try again.';
            submitBtn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Try Again';
            submitBtn.style.background = 'linear-gradient(135deg, #EF4444, #DC2626)';
            var errEl = contactForm.querySelector('.form-submit-error');
            if (!errEl) {
              errEl = document.createElement('p');
              errEl.className = 'form-submit-error';
              errEl.style.color = '#EF4444';
              errEl.style.fontSize = '0.85rem';
              errEl.style.marginTop = '10px';
              contactForm.appendChild(errEl);
            }
            errEl.textContent = msg;
          }

          setTimeout(function() {
            submitBtn.innerHTML = originalHTML;
            submitBtn.style.background = '';
            submitBtn.disabled = false;
            var errEl = contactForm.querySelector('.form-submit-error');
            if (errEl) errEl.remove();
          }, 3000);
        }).catch(function() {
          submitBtn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Try Again';
          submitBtn.style.background = 'linear-gradient(135deg, #EF4444, #DC2626)';
          setTimeout(function() {
            submitBtn.innerHTML = originalHTML;
            submitBtn.style.background = '';
            submitBtn.disabled = false;
          }, 3000);
        });
      }
    });
  })();

  // ===== NEWSLETTER FORM =====
  (function initNewsletter() {
    var newsletterForm = document.querySelector('.newsletter-form');
    if (!newsletterForm) return;

    newsletterForm.addEventListener('submit', function(e) {
      e.preventDefault();
      var input = this.querySelector('input');
      var btn = this.querySelector('button');

      if (!input || !btn) return;

      if (input.value.trim()) {
        var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailPattern.test(input.value.trim())) {
          input.style.borderColor = '#EF4444';
          input.setAttribute('title', 'Please enter a valid email');
          return;
        }

        var originalHTML = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        btn.disabled = true;

        fetch('/api/newsletter.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ email: input.value.trim() })
        }).then(function(res) {
          return res.json();
        }).then(function(data) {
          var ok = data && data.success;
          btn.innerHTML = ok ? '<i class="fas fa-check"></i>' : '<i class="fas fa-exclamation-triangle"></i>';
          btn.style.background = ok ? 'linear-gradient(135deg, #10B981, #059669)' : 'linear-gradient(135deg, #EF4444, #DC2626)';
          if (ok) input.value = '';
          input.style.borderColor = '';
          setTimeout(function() {
            btn.innerHTML = originalHTML;
            btn.style.background = '';
            btn.disabled = false;
          }, 2500);
        }).catch(function() {
          btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i>';
          btn.style.background = 'linear-gradient(135deg, #EF4444, #DC2626)';
          setTimeout(function() {
            btn.innerHTML = originalHTML;
            btn.style.background = '';
            btn.disabled = false;
          }, 2500);
        });
      }
    });
  })();

  // ===== PROPERTY CARD HEART / LIKE =====
  document.addEventListener('click', function(e) {
    var heart = e.target.closest('.card-heart');
    if (!heart) return;
    e.preventDefault();
    e.stopPropagation();
    heart.classList.toggle('liked');
    if (heart.classList.contains('liked')) {
      heart.innerHTML = '<i class="fas fa-heart"></i>';
    } else {
      heart.innerHTML = '<i class="far fa-heart"></i>';
    }
  });

});
