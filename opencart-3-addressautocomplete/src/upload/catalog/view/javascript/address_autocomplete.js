(function () {
  'use strict';

  var cfg = window.ocAddressAutocompleteConfig;
  if (!cfg) return;

  var GROUPS = [
    {
      prefix: 'payment',
      address1: '#input-payment-address-1',
      address2: '#input-payment-address-2',
      city: '#input-payment-city',
      postcode: '#input-payment-postcode',
      country: '#input-payment-country',
      zone: '#input-payment-zone'
    },
    {
      prefix: 'shipping',
      address1: '#input-shipping-address-1',
      address2: '#input-shipping-address-2',
      city: '#input-shipping-city',
      postcode: '#input-shipping-postcode',
      country: '#input-shipping-country',
      zone: '#input-shipping-zone'
    },
    {
      prefix: 'account',
      address1: '#input-address-1',
      address2: '#input-address-2',
      city: '#input-city',
      postcode: '#input-postcode',
      country: '#input-country',
      zone: '#input-zone'
    }
  ];

  var googleLoaded = false;
  var googleCallbacks = [];

  function loadGoogleMaps(cb) {
    if (window.google && window.google.maps && window.google.maps.places) {
      cb();
      return;
    }
    googleCallbacks.push(cb);
    if (googleLoaded) return;
    googleLoaded = true;
    window.__ocAacGoogleReady = function () {
      var cbs = googleCallbacks.slice();
      googleCallbacks = [];
      cbs.forEach(function (fn) { fn(); });
    };
    var s = document.createElement('script');
    s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(cfg.googleKey) + '&libraries=places&callback=__ocAacGoogleReady';
    s.async = true;
    s.defer = true;
    document.head.appendChild(s);
  }

  function setInputValue(sel, val) {
    var el = document.querySelector(sel);
    if (!el || typeof val !== 'string') return;
    el.value = val;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function applyCountryAndZone(group, iso2, countryName, stateName, stateCode) {
    var countryEl = document.querySelector(group.country);
    var zoneEl = document.querySelector(group.zone);
    if (!countryEl) return;

    var url = cfg.resolveUrl
      + (cfg.resolveUrl.indexOf('?') === -1 ? '?' : '&')
      + 'iso_code_2=' + encodeURIComponent(iso2 || '')
      + '&country=' + encodeURIComponent(countryName || '')
      + '&state=' + encodeURIComponent(stateName || '')
      + '&state_code=' + encodeURIComponent(stateCode || '');

    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.country_id) return;
        var targetCountry = String(res.country_id);
        var targetZone = res.zone_id ? String(res.zone_id) : '';

        if (zoneEl && targetZone) {
          zoneEl.setAttribute('data-oc-value', targetZone);
        }

        if (countryEl.value !== targetCountry) {
          if (zoneEl && targetZone) {
            var done = false;
            var observer = new MutationObserver(function () {
              if (done) return;
              var opt = zoneEl.querySelector('option[value="' + targetZone + '"]');
              if (opt) {
                done = true;
                zoneEl.value = targetZone;
                zoneEl.dispatchEvent(new Event('change', { bubbles: true }));
                observer.disconnect();
              }
            });
            observer.observe(zoneEl, { childList: true });
            window.setTimeout(function () { observer.disconnect(); }, 4000);
          }

          countryEl.value = targetCountry;
          countryEl.dispatchEvent(new Event('change', { bubbles: true }));
          if (window.jQuery) {
            window.jQuery(countryEl).trigger('change');
          }
        } else if (zoneEl && targetZone) {
          zoneEl.value = targetZone;
          zoneEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
      })
      .catch(function () {});
  }

  function formatPhotonLabel(p) {
    var parts = [];
    var street = [p.housenumber, p.street].filter(Boolean).join(' ').trim();
    if (street) parts.push(street);
    else if (p.name) parts.push(p.name);
    if (p.city || p.town || p.village) parts.push(p.city || p.town || p.village);
    if (p.state) parts.push(p.state);
    if (p.postcode) parts.push(p.postcode);
    if (p.country) parts.push(p.country);
    return parts.join(', ');
  }

  function fillFromPhotonFeature(group, feature) {
    var p = (feature && feature.properties) || {};
    var street = [p.housenumber, p.street].filter(Boolean).join(' ').trim() || p.name || '';
    var subline = p.district || p.suburb || '';
    var city = p.city || p.town || p.village || p.county || '';

    setInputValue(group.address1, street);
    if (subline && subline !== city) {
      setInputValue(group.address2, subline);
    }
    setInputValue(group.city, city);
    setInputValue(group.postcode, p.postcode || '');
    applyCountryAndZone(group, p.countrycode || '', p.country || '', p.state || '', '');
  }

  function fillFromNominatim(group, data) {
    var a = (data && data.address) || {};
    var street = [a.house_number, a.road || a.pedestrian].filter(Boolean).join(' ').trim();
    var city = a.city || a.town || a.village || a.municipality || a.county || '';
    setInputValue(group.address1, street || (data.display_name ? data.display_name.split(',')[0] : ''));
    setInputValue(group.city, city);
    setInputValue(group.postcode, a.postcode || '');
    applyCountryAndZone(group, (a.country_code || '').toUpperCase(), a.country || '', a.state || '', '');
  }

  function fillFromGooglePlace(group, place) {
    var comps = (place && place.address_components) || [];
    var getComp = function (type, short) {
      for (var i = 0; i < comps.length; i++) {
        if (comps[i].types && comps[i].types.indexOf(type) !== -1) {
          return short ? comps[i].short_name : comps[i].long_name;
        }
      }
      return '';
    };

    var streetNum = getComp('street_number', false);
    var route = getComp('route', false);
    var address1 = [streetNum, route].filter(Boolean).join(' ').trim() || (place.name || '');
    var address2 = getComp('subpremise', false) || getComp('neighborhood', false);
    var city = getComp('locality', false) || getComp('postal_town', false) || getComp('administrative_area_level_2', false);
    var postcode = getComp('postal_code', false);
    var countryCode = getComp('country', true);
    var countryName = getComp('country', false);
    var stateName = getComp('administrative_area_level_1', false);
    var stateCode = getComp('administrative_area_level_1', true);

    setInputValue(group.address1, address1);
    if (address2) setInputValue(group.address2, address2);
    setInputValue(group.city, city);
    setInputValue(group.postcode, postcode);
    applyCountryAndZone(group, countryCode, countryName, stateName, stateCode);
  }

  function attachOsm(input, group) {
    var wrap = input.parentElement;
    if (wrap) wrap.classList.add('oc-aac-wrap');

    var list = document.createElement('ul');
    list.className = 'oc-aac-list';
    list.hidden = true;
    wrap.appendChild(list);

    var timer = null;
    var activeReq = 0;

    function closeList() {
      list.hidden = true;
      list.innerHTML = '';
    }

    input.setAttribute('autocomplete', 'off');
    input.addEventListener('input', function () {
      var q = input.value.trim();
      window.clearTimeout(timer);
      if (q.length < 3) {
        closeList();
        return;
      }
      var reqId = ++activeReq;
      list.innerHTML = '<li class="oc-aac-credit">' + (cfg.labels.searching || 'Searching...') + '</li>';
      list.hidden = false;

      timer = window.setTimeout(function () {
        var url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=5&q=' + encodeURIComponent(q);
        if (cfg.countries && cfg.countries.length) {
          url += '&countrycodes=' + encodeURIComponent(cfg.countries.join(','));
        }
        fetch(url, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (results) {
            if (reqId !== activeReq) return;
            list.innerHTML = '';
            if (!Array.isArray(results) || !results.length) {
              var empty = document.createElement('li');
              empty.className = 'oc-aac-credit';
              empty.textContent = cfg.labels.noResults || 'No matching address found';
              list.appendChild(empty);
              list.hidden = false;
              return;
            }
            results.slice(0, 5).forEach(function (item) {
              var li = document.createElement('li');
              li.className = 'oc-aac-item';
              li.textContent = item.display_name || '';
              li.addEventListener('mousedown', function (e) {
                e.preventDefault();
                fillFromNominatim(group, item);
                closeList();
              });
              list.appendChild(li);
            });
            var credit = document.createElement('li');
            credit.className = 'oc-aac-credit';
            credit.textContent = cfg.labels.poweredByOsm;
            list.appendChild(credit);
            list.hidden = false;
          })
          .catch(closeList);
      }, 350);
    });

    input.addEventListener('blur', function () {
      window.setTimeout(closeList, 180);
    });
  }

  function attachGoogle(input, group) {
    loadGoogleMaps(function () {
      var opts = {
        types: ['address'],
        fields: ['address_components', 'name']
      };
      if (cfg.countries && cfg.countries.length) {
        opts.componentRestrictions = { country: cfg.countries.slice(0, 5) };
      }
      var ac = new window.google.maps.places.Autocomplete(input, opts);
      ac.addListener('place_changed', function () {
        var place = ac.getPlace();
        if (place && place.address_components) {
          fillFromGooglePlace(group, place);
        }
      });
    });
  }

  function attachGeolocationButton(input, group) {
    if (!cfg.geolocation || !navigator.geolocation) return;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-sm btn-outline-secondary oc-aac-geo-btn';
    btn.textContent = cfg.labels.useLocation;
    btn.addEventListener('click', function () {
      btn.disabled = true;
      btn.textContent = cfg.labels.locating;
      navigator.geolocation.getCurrentPosition(
        function (pos) {
          var lat = pos.coords.latitude;
          var lon = pos.coords.longitude;
          if (cfg.provider === 'google' && cfg.googleKey) {
            loadGoogleMaps(function () {
              var geocoder = new window.google.maps.Geocoder();
              geocoder.geocode({ location: { lat: lat, lng: lon } }, function (results, status) {
                btn.disabled = false;
                btn.textContent = cfg.labels.useLocation;
                if (status === 'OK' && results && results[0]) {
                  fillFromGooglePlace(group, results[0]);
                }
              });
            });
          } else {
            fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&lat=' + encodeURIComponent(lat) + '&lon=' + encodeURIComponent(lon))
              .then(function (r) { return r.json(); })
              .then(function (data) {
                fillFromNominatim(group, data);
              })
              .finally(function () {
                btn.disabled = false;
                btn.textContent = cfg.labels.useLocation;
              });
          }
        },
        function () {
          btn.disabled = false;
          btn.textContent = cfg.labels.useLocation;
          window.alert(cfg.labels.geoFailed);
        },
        { timeout: 10000 }
      );
    });
    input.parentElement.appendChild(btn);
  }

  function bindAll() {
    GROUPS.forEach(function (group) {
      var input = document.querySelector(group.address1);
      if (!input || input.dataset.ocAacBound === '1') return;
      input.dataset.ocAacBound = '1';
      if (cfg.provider === 'google' && cfg.googleKey) {
        attachGoogle(input, group);
      } else {
        attachOsm(input, group);
      }
      attachGeolocationButton(input, group);
    });
  }

  bindAll();
  var domObserver = new MutationObserver(bindAll);
  domObserver.observe(document.body, { childList: true, subtree: true });
})();
