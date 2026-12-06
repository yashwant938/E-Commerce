/* FIELD / HOUSE · PropTech 3D Spatial, Quant Valuation & Cryptographic Escrow Studio */

// ============================================================================
// 1. PURE-JS SHA-256 & HMAC-SHA256 (Matches ContractEnvelope.php & EscrowStateMachine.php)
// ============================================================================
const K256 = new Uint32Array([
  0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
  0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
  0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
  0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
  0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
  0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
  0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
  0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
]);

function utf8Bytes(str) {
  return new TextEncoder().encode(String(str));
}

function sha256Bytes(msgBytes) {
  const l = msgBytes.length;
  const bitLenHi = Math.floor((l * 8) / 0x100000000);
  const bitLenLo = (l * 8) >>> 0;
  const padLen = ((l + 9 + 63) & ~63);
  const buf = new Uint8Array(padLen);
  buf.set(msgBytes);
  buf[l] = 0x80;
  const view = new DataView(buf.buffer);
  view.setUint32(padLen - 8, bitLenHi, false);
  view.setUint32(padLen - 4, bitLenLo, false);

  let h0 = 0x6a09e667, h1 = 0xbb67ae85, h2 = 0x3c6ef372, h3 = 0xa54ff53a;
  let h4 = 0x510e527f, h5 = 0x9b05688c, h6 = 0x1f83d9ab, h7 = 0x5be0cd19;
  const w = new Uint32Array(64);

  for (let i = 0; i < padLen; i += 64) {
    for (let t = 0; t < 16; t++) w[t] = view.getUint32(i + t * 4, false);
    for (let t = 16; t < 64; t++) {
      const x = w[t - 15];
      const s0 = ((x >>> 7) | (x << 25)) ^ ((x >>> 18) | (x << 14)) ^ (x >>> 3);
      const y = w[t - 2];
      const s1 = ((y >>> 17) | (y << 15)) ^ ((y >>> 19) | (y << 13)) ^ (y >>> 10);
      w[t] = (w[t - 16] + s0 + w[t - 7] + s1) >>> 0;
    }
    let a = h0, b = h1, c = h2, d = h3, e = h4, f = h5, g = h6, h = h7;
    for (let t = 0; t < 64; t++) {
      const S1 = ((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7));
      const ch = (e & f) ^ (~e & g);
      const temp1 = (h + S1 + ch + K256[t] + w[t]) >>> 0;
      const S0 = ((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10));
      const maj = (a & b) ^ (a & c) ^ (b & c);
      const temp2 = (S0 + maj) >>> 0;
      h = g; g = f; f = e; e = (d + temp1) >>> 0;
      d = c; c = b; b = a; a = (temp1 + temp2) >>> 0;
    }
    h0 = (h0 + a) >>> 0; h1 = (h1 + b) >>> 0; h2 = (h2 + c) >>> 0; h3 = (h3 + d) >>> 0;
    h4 = (h4 + e) >>> 0; h5 = (h5 + f) >>> 0; h6 = (h6 + g) >>> 0; h7 = (h7 + h) >>> 0;
  }

  const out = new Uint8Array(32);
  const outView = new DataView(out.buffer);
  [h0, h1, h2, h3, h4, h5, h6, h7].forEach((word, idx) => outView.setUint32(idx * 4, word, false));
  return out;
}

function bytesToHex(bytes) {
  return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
}

function sha256Hex(str) {
  return bytesToHex(sha256Bytes(utf8Bytes(str)));
}

function hmacSha256Hex(message, secret) {
  let keyBytes = utf8Bytes(secret);
  if (keyBytes.length > 64) keyBytes = sha256Bytes(keyBytes);
  const kPad = new Uint8Array(64);
  kPad.set(keyBytes);
  const oKeyPad = new Uint8Array(64);
  const iKeyPad = new Uint8Array(64);
  for (let i = 0; i < 64; i++) {
    oKeyPad[i] = kPad[i] ^ 0x5c;
    iKeyPad[i] = kPad[i] ^ 0x36;
  }
  const msgBytes = utf8Bytes(message);
  const innerInput = new Uint8Array(64 + msgBytes.length);
  innerInput.set(iKeyPad);
  innerInput.set(msgBytes, 64);
  const innerHash = sha256Bytes(innerInput);

  const outerInput = new Uint8Array(64 + 32);
  outerInput.set(oKeyPad);
  outerInput.set(innerHash, 64);
  return bytesToHex(sha256Bytes(outerInput));
}

// ============================================================================
// 2. PROPERTY CATALOG & HEDONIC VALUATION ENGINE (Matches HedonicValuationEngine.php)
// ============================================================================
const DISTRICTS = {
  1: { name: 'North Quarter', multiplier: 1.18, baseYield: 0.042, transit: 92, floodSafe: 95, quiet: 84 },
  2: { name: 'Garden District', multiplier: 1.12, baseYield: 0.046, transit: 88, floodSafe: 91, quiet: 94 },
  3: { name: 'Lake Quarter', multiplier: 1.24, baseYield: 0.040, transit: 81, floodSafe: 89, quiet: 96 },
  4: { name: 'Tech Corridor', multiplier: 1.28, baseYield: 0.051, transit: 97, floodSafe: 93, quiet: 78 },
  5: { name: 'Heritage Core', multiplier: 1.15, baseYield: 0.039, transit: 86, floodSafe: 90, quiet: 88 },
  6: { name: 'Waterfront Reach', multiplier: 1.34, baseYield: 0.044, transit: 89, floodSafe: 87, quiet: 95 }
};

const AMENITIES = {
  1: { name: 'Solar Roof Microgrid', saleBonus: 240000, rentBonus: 1400, keyword: 'solar' },
  2: { name: 'EV Fast Charger', saleBonus: 135000, rentBonus: 850, keyword: 'ev' },
  3: { name: 'Private Terrace', saleBonus: 290000, rentBonus: 1800, keyword: 'terrace' },
  4: { name: 'Metro < 400m', saleBonus: 310000, rentBonus: 2100, keyword: 'metro' },
  5: { name: 'Rainwater & Greywater', saleBonus: 120000, rentBonus: 700, keyword: 'rainwater' },
  6: { name: '24x7 Biometric Access', saleBonus: 160000, rentBonus: 950, keyword: 'biometric' }
};

const PROPERTIES = {
  prop_willow_01: {
    uid: 'prop_willow_01',
    title: 'Willow House',
    type: 'sale',
    typeCode: '1',
    locationId: 1,
    priceInr: 7200000,
    sizeSqm: 210,
    beds: 3,
    stories: 3,
    sunScore: 88,
    amenities: [1, 3, 4],
    address: '14 Willow Courtyard, North Quarter',
    sellerName: 'Aarav Mehta (ID #10)',
    floors: [
      { level: 'L1 · Ground Slab', usage: 'Double Atrium + EV Courtyard + Rain Cistern', area: '82 sq.m', color: '#47705c' },
      { level: 'L2 · Living Core', usage: '3 Acoustic Bedrooms + Study Gallery', area: '78 sq.m', color: '#5c8a73' },
      { level: 'L3 · Crown Deck', usage: '6.4 kWp Solar Microgrid + Sky Terrace', area: '50 sq.m', color: '#b18c56' }
    ]
  },
  prop_parkside_02: {
    uid: 'prop_parkside_02',
    title: 'Parkside Studio',
    type: 'rent',
    typeCode: '0',
    locationId: 2,
    priceInr: 18000,
    sizeSqm: 68,
    beds: 1,
    stories: 2,
    sunScore: 82,
    amenities: [2, 4, 6],
    address: '8 Parkside Glass Studio, Garden District',
    sellerName: 'Kabir Sen (ID #11)',
    floors: [
      { level: 'L1 · Podium Base', usage: 'Biometric Lobby + Fast EV Dock', area: '34 sq.m', color: '#526f5e' },
      { level: 'L2 · Studio Loft', usage: 'Double-Glazed Botanical Living Suite', area: '34 sq.m', color: '#b18c56' }
    ]
  },
  prop_terrace_03: {
    uid: 'prop_terrace_03',
    title: 'Terrace Residence',
    type: 'sale',
    typeCode: '1',
    locationId: 3,
    priceInr: 5400000,
    sizeSqm: 135,
    beds: 2,
    stories: 2,
    sunScore: 91,
    amenities: [1, 3, 5],
    address: '22 Lakeview Esplanade, Lake Quarter',
    sellerName: 'Meera Iyer (ID #14)',
    floors: [
      { level: 'L1 · Garden Level', usage: 'Lakefront Lounge + Greywater Filtration', area: '75 sq.m', color: '#3f6a64' },
      { level: 'L2 · Terrace Level', usage: '2 Lake Suites + Cantilever Solar Deck', area: '60 sq.m', color: '#b18c56' }
    ]
  },
  prop_solstice_04: {
    uid: 'prop_solstice_04',
    title: 'Solstice Sky Loft',
    type: 'sale',
    typeCode: '1',
    locationId: 4,
    priceInr: 9600000,
    sizeSqm: 195,
    beds: 3,
    stories: 3,
    sunScore: 94,
    amenities: [1, 2, 3, 4, 6],
    address: '104 Quantum Avenue, Tech Corridor',
    sellerName: 'Rohan Malhotra (ID #18)',
    floors: [
      { level: 'L1 · Smart Dock', usage: 'Dual EV Supercharger + Biometric Vault', area: '65 sq.m', color: '#3b5c6e' },
      { level: 'L2 · Living Matrix', usage: 'Acoustic Work-Live Studio + 3 Suites', area: '75 sq.m', color: '#537b91' },
      { level: 'L3 · Helio Crown', usage: '8.2 kWp Bifacial Solar Array + Sky Lounge', area: '55 sq.m', color: '#b18c56' }
    ]
  },
  prop_banyan_05: {
    uid: 'prop_banyan_05',
    title: 'Banyan Courtyard',
    type: 'rent',
    typeCode: '0',
    locationId: 5,
    priceInr: 32000,
    sizeSqm: 120,
    beds: 2,
    stories: 2,
    sunScore: 76,
    amenities: [3, 5],
    address: '9 Old Banyan Lane, Heritage Core',
    sellerName: 'Vikramaditya Rao (ID #21)',
    floors: [
      { level: 'L1 · Veranda Court', usage: 'Laterite Stone Courtyard + Rainwater Well', area: '68 sq.m', color: '#7a5948' },
      { level: 'L2 · Timber Gallery', usage: '2 Heritage Suites + Shaded Loggia', area: '52 sq.m', color: '#b18c56' }
    ]
  },
  prop_veridian_06: {
    uid: 'prop_veridian_06',
    title: 'Veridian Pavilion',
    type: 'sale',
    typeCode: '1',
    locationId: 6,
    priceInr: 11800000,
    sizeSqm: 245,
    beds: 4,
    stories: 3,
    sunScore: 95,
    amenities: [1, 2, 3, 4, 5, 6],
    address: '1 Pierhead Promenade, Waterfront Reach',
    sellerName: 'Ananya Deshmukh (ID #27)',
    floors: [
      { level: 'L1 · Marine Podium', usage: 'Flood-Resilient Pier + EV & Greywater Core', area: '95 sq.m', color: '#2f635b' },
      { level: 'L2 · Panorama Level', usage: '4 Waterfront Suites + Cross-Breeze Atrium', area: '90 sq.m', color: '#458278' },
      { level: 'L3 · Solar Penthouse', usage: '9.6 kWp Solar Canopy + Horizon Terrace', area: '60 sq.m', color: '#b18c56' }
    ]
  }
};

function evaluateHedonic(prop, vacancyDays = 18) {
  const isRent = prop.type === 'rent';
  const loc = DISTRICTS[prop.locationId] || DISTRICTS[1];
  const baseRate = isRent ? 195.0 : 34500.0;
  const structuralBase = prop.sizeSqm * baseRate;
  const locationPremium = structuralBase * (loc.multiplier - 1.0);
  const amenityPremium = prop.amenities.reduce((sum, id) => {
    const a = AMENITIES[id];
    return sum + (a ? (isRent ? a.rentBonus : a.saleBonus) : 0);
  }, 0);
  const daylightFactor = ((prop.sunScore - 70.0) / 100.0) * 0.18;
  const daylightPremium = (structuralBase + locationPremium) * daylightFactor;
  const fairPrice = Math.round(structuralBase + locationPremium + amenityPremium + daylightPremium);
  const deltaPct = Number((((prop.priceInr - fairPrice) / fairPrice) * 100).toFixed(2));

  let verdict = 'OVERPRICED_RISK';
  let verdictLabel = 'OVERPRICED RISK';
  if (deltaPct <= -5.0) {
    verdict = 'UNDERVALUED_GEM';
    verdictLabel = 'UNDERVALUED GEM';
  } else if (deltaPct <= 4.0) {
    verdict = 'FAIR_MARKET';
    verdictLabel = 'FAIR MARKET';
  } else if (deltaPct <= 12.0) {
    verdict = 'PREMIUM_PRICED';
    verdictLabel = 'PREMIUM PRICED';
  }

  const annualRent = isRent ? prop.priceInr * 12 : fairPrice * loc.baseYield;
  const capitalVal = isRent ? fairPrice * 240 : prop.priceInr;
  const occRatio = (365 - vacancyDays) / 365;
  const egi = annualRent * occRatio;
  const noi = egi * 0.84;
  const netCapRate = Number(((noi / capitalVal) * 100).toFixed(2));

  return {
    structuralBase: Math.round(structuralBase),
    locationPremium: Math.round(locationPremium),
    amenityPremium: Math.round(amenityPremium),
    daylightPremium: Math.round(daylightPremium),
    fairPrice,
    listedPrice: prop.priceInr,
    deltaPct,
    verdict,
    verdictLabel,
    noi: Math.round(noi),
    netCapRate,
    capitalVal: Math.round(capitalVal)
  };
}

function formatInr(amount, isRent = false) {
  const num = Math.round(Number(amount));
  const formatted = '₹ ' + num.toLocaleString('en-IN');
  return isRent ? `${formatted}/mo` : formatted;
}

function formatCompactInr(amount, isRent = false) {
  if (isRent) return `₹ ${(amount / 1000).toFixed(1)}k/mo`;
  if (amount >= 10000000) return `₹ ${(amount / 10000000).toFixed(2)} Cr`;
  return `₹ ${(amount / 100000).toFixed(1)} L`;
}

// ============================================================================
// 3. NATURAL LANGUAGE TO PDO SQL COMPILER & FILTERING (Matches NaturalLanguageSearch.php)
// ============================================================================
const typeSelect = document.querySelector('#type');
const districtSelect = document.querySelector('#district-filter');
const verdictSelect = document.querySelector('#verdict-filter');
const nlInput = document.querySelector('#nl-query');
const listings = [...document.querySelectorAll('#listings article')];
const countEl = document.querySelector('#count');
const astTokensEl = document.querySelector('#ast-tokens');
const astTokenCountEl = document.querySelector('#ast-token-count');
const compiledSqlEl = document.querySelector('#compiled-sql');
const compiledParamsEl = document.querySelector('#compiled-params');
const sqliBadgeEl = document.querySelector('#sqli-status-badge');

function parseAmountToken(raw) {
  const m = String(raw).trim().match(/^([0-9]+(?:\.[0-9]+)?)\s*(cr|crore|l|lac|lakh|k|thousand)?$/i);
  if (!m) return null;
  const val = parseFloat(m[1]);
  const unit = (m[2] || '').toLowerCase();
  if (unit === 'cr' || unit === 'crore') return Math.round(val * 10000000);
  if (unit === 'l' || unit === 'lac' || unit === 'lakh') return Math.round(val * 100000);
  if (unit === 'k' || unit === 'thousand') return Math.round(val * 1000);
  return Math.round(val);
}

function compileNaturalLanguageQuery(rawText, uiType, uiDistrict) {
  const norm = String(rawText || '').toLowerCase().trim();
  const tokens = [];
  const types = [];

  if (uiType === 'sale') {
    types.push('1');
    tokens.push({ label: 'UI TYPE: SALE (1)' });
  } else if (uiType === 'rent') {
    types.push('0');
    tokens.push({ label: 'UI TYPE: RENT (0)' });
  } else {
    if (/\b(rent|lease|monthly|studio)\b/.test(norm)) {
      types.push('0');
      tokens.push({ label: 'NL TYPE: RENT (0)' });
    }
    if (/\b(sale|buy|purchase|own)\b/.test(norm)) {
      types.push('1');
      tokens.push({ label: 'NL TYPE: SALE (1)' });
    }
  }
  const effectiveTypes = types.length ? types : ['0', '1'];

  let minBudget = '';
  let maxBudget = '';
  const betweenMatch = norm.match(/\bbetween\s+([0-9.]+\s*(?:cr|crore|l|lac|lakh|k|thousand)?)\s+(?:and|to|-)\s+([0-9.]+\s*(?:cr|crore|l|lac|lakh|k|thousand)?)/);
  if (betweenMatch) {
    const p1 = parseAmountToken(betweenMatch[1]);
    const p2 = parseAmountToken(betweenMatch[2]);
    if (p1 !== null && p2 !== null) {
      minBudget = String(Math.min(p1, p2));
      maxBudget = String(Math.max(p1, p2));
      tokens.push({ label: `MIN: ₹${Number(minBudget).toLocaleString('en-IN')}` });
      tokens.push({ label: `MAX: ₹${Number(maxBudget).toLocaleString('en-IN')}` });
    }
  } else {
    const underMatch = norm.match(/\b(?:under|below|max|upto|less than|<=)\s*₹?\s*([0-9.]+\s*(?:cr|crore|l|lac|lakh|k|thousand)?)/);
    if (underMatch) {
      const pMax = parseAmountToken(underMatch[1]);
      if (pMax !== null) {
        maxBudget = String(pMax);
        tokens.push({ label: `MAX: ₹${Number(maxBudget).toLocaleString('en-IN')}` });
      }
    }
    const overMatch = norm.match(/\b(?:over|above|min|from|more than|>=)\s*₹?\s*([0-9.]+\s*(?:cr|crore|l|lac|lakh|k|thousand)?)/);
    if (overMatch) {
      const pMin = parseAmountToken(overMatch[1]);
      if (pMin !== null) {
        minBudget = String(pMin);
        tokens.push({ label: `MIN: ₹${Number(minBudget).toLocaleString('en-IN')}` });
      }
    }
  }

  const locations = [];
  if (uiDistrict && uiDistrict !== 'all') {
    locations.push(String(uiDistrict));
    tokens.push({ label: `DISTRICT #${uiDistrict}` });
  } else {
    const locMap = [
      ['north quarter', 1], ['north', 1], ['willow', 1],
      ['garden district', 2], ['garden', 2], ['parkside', 2],
      ['lake quarter', 3], ['lake', 3],
      ['tech corridor', 4], ['tech', 4], ['solstice', 4],
      ['heritage core', 5], ['heritage', 5], ['banyan', 5],
      ['waterfront reach', 6], ['waterfront', 6], ['veridian', 6]
    ];
    locMap.forEach(([phrase, id]) => {
      if (norm.includes(phrase) && !locations.includes(String(id))) {
        locations.push(String(id));
        tokens.push({ label: `LOC: ${DISTRICTS[id].name.toUpperCase()} (#${id})` });
      }
    });
  }
  const effectiveLocations = locations.length ? locations : ['1', '2', '3', '4', '5', '6'];

  const amenities = [];
  const amMap = [
    ['solar', 1], ['microgrid', 1],
    ['ev', 2], ['charger', 2], ['parking', 2],
    ['terrace', 3], ['balcony', 3],
    ['metro', 4], ['transit', 4],
    ['rainwater', 5], ['water', 5],
    ['biometric', 6], ['security', 6]
  ];
  amMap.forEach(([word, id]) => {
    if (norm.includes(word) && !amenities.includes(String(id))) {
      amenities.push(String(id));
      tokens.push({ label: `AMENITY: ${word.toUpperCase()} (#${id})` });
    }
  });
  const effectiveAmenities = amenities.length ? amenities : ['1', '2', '3', '4', '5', '6'];

  let searchKeyword = '';
  const quoteMatch = String(rawText || '').match(/"([^"]{1,64})"/);
  const hasSqliAttempt = /('|--|;\s*drop|\bor\s+1\s*=\s*1)/i.test(rawText || '');
  if (quoteMatch) {
    searchKeyword = quoteMatch[1];
    tokens.push({ label: `BOUND LITERAL: "${searchKeyword}"` });
  } else if (hasSqliAttempt) {
    searchKeyword = rawText.trim();
    tokens.push({ label: `BOUND LITERAL (NEUTRALIZED): ${searchKeyword}` });
  }

  // Build exact parameterized SQL matching PropertySearch.php
  const params = { avi_date: '2027-06-01', search: `%${searchKeyword}%` };
  const locSlots = effectiveLocations.map((v, i) => {
    params[`location${i}`] = Number(v);
    return `:location${i}`;
  }).join(',');
  const typeSlots = effectiveTypes.map((v, i) => {
    params[`type${i}`] = Number(v);
    return `:type${i}`;
  }).join(',');
  const amClauses = effectiveAmenities.map((v, i) => {
    params[`amenity${i}`] = `%${v}%`;
    return `p.amenity LIKE :amenity${i}`;
  }).join(' OR ');

  let sql = `SELECT p.*, l.location_name AS \`location\`, p.location AS location_id ` +
    `FROM property p LEFT JOIN locations l ON l.location_id = p.location ` +
    `WHERE p.location IN (${locSlots}) AND (${amClauses}) ` +
    `AND p.property_type IN (${typeSlots}) AND DATE(p.available_from) <= :avi_date ` +
    `AND p.address LIKE :search AND p.isActive=1`;
  if (minBudget !== '') {
    sql += ` AND p.price >= :min_budget`;
    params.min_budget = minBudget;
  }
  if (maxBudget !== '') {
    sql += ` AND p.price <= :max_budget`;
    params.max_budget = maxBudget;
  }
  sql += ` ORDER BY p.property_id DESC`;

  return {
    tokens,
    effectiveTypes,
    effectiveLocations,
    requiredAmenities: amenities,
    minBudget: minBudget === '' ? null : Number(minBudget),
    maxBudget: maxBudget === '' ? null : Number(maxBudget),
    searchKeyword,
    hasSqliAttempt,
    sql,
    params
  };
}

function refreshMarketplaceFilters() {
  const uiType = typeSelect ? typeSelect.value : 'all';
  const uiDistrict = districtSelect ? districtSelect.value : 'all';
  const uiVerdict = verdictSelect ? verdictSelect.value : 'all';
  const rawQuery = nlInput ? nlInput.value : '';

  const compiled = compileNaturalLanguageQuery(rawQuery, uiType, uiDistrict);

  // Render AST chips & SQL
  if (astTokensEl) {
    if (compiled.tokens.length === 0) {
      astTokensEl.innerHTML = `<span class="ast-chip">ALL TYPES (0, 1)</span><span class="ast-chip">ALL 6 DISTRICTS</span><span class="ast-chip">NO BUDGET CAP</span>`;
      if (astTokenCountEl) astTokenCountEl.textContent = 'DEFAULT SCOPE';
    } else {
      astTokensEl.innerHTML = compiled.tokens.map(t => `<span class="ast-chip">${escapeHtml(t.label)}</span>`).join('');
      if (astTokenCountEl) astTokenCountEl.textContent = `${compiled.tokens.length} AST TOKENS`;
    }
  }
  if (compiledSqlEl) compiledSqlEl.textContent = compiled.sql;
  if (compiledParamsEl) compiledParamsEl.textContent = 'Bound PDO Params: ' + JSON.stringify(compiled.params);
  if (sqliBadgeEl) {
    sqliBadgeEl.textContent = compiled.hasSqliAttempt
      ? '🛡️ SQLi PAYLOAD ISOLATED IN :search VALUE BINDING'
      : 'SQLi NEUTRALIZED · BOUND PARAMS';
  }

  for (const card of listings) {
    const propId = card.dataset.id;
    const prop = PROPERTIES[propId];
    const cardType = card.dataset.type;
    const cardTypeCode = cardType === 'rent' ? '0' : '1';
    const cardLoc = String(card.dataset.location || '1');
    const cardPrice = Number(card.dataset.price || 0);
    const cardAmenities = (card.dataset.amenities || '').split(',').filter(Boolean);
    const val = prop ? evaluateHedonic(prop) : null;

    // Update card valuation badge dynamically
    const verdictSlot = card.querySelector('[data-verdict-slot]');
    const fairSlot = card.querySelector('[data-fair-slot]');
    if (val && verdictSlot && fairSlot) {
      verdictSlot.textContent = `${val.verdictLabel} (${val.deltaPct > 0 ? '+' : ''}${val.deltaPct}%)`;
      fairSlot.textContent = `Fair: ${formatCompactInr(val.fairPrice, prop.type === 'rent')}`;
    }

    let match = true;
    // Always preserve exact #type compatibility first
    if (uiType !== 'all' && cardType !== uiType) match = false;
    if (!compiled.effectiveTypes.includes(cardTypeCode)) match = false;
    if (!compiled.effectiveLocations.includes(cardLoc)) match = false;
    if (compiled.minBudget !== null && cardPrice < compiled.minBudget) match = false;
    if (compiled.maxBudget !== null && cardPrice > compiled.maxBudget) match = false;
    if (compiled.requiredAmenities.length > 0) {
      const hasAllReq = compiled.requiredAmenities.every(reqId => cardAmenities.includes(reqId));
      if (!hasAllReq) match = false;
    }
    if (uiVerdict === 'UNDERVALUED_GEM' && val && val.verdict !== 'UNDERVALUED_GEM') match = false;
    if (uiVerdict === 'FAIR_MARKET' && val && !['UNDERVALUED_GEM', 'FAIR_MARKET'].includes(val.verdict)) match = false;
    // If an injection payload was tested, show that no unauthorized rows leak and literal address match is used
    if (compiled.searchKeyword && !compiled.hasSqliAttempt) {
      const hay = `${prop ? prop.title : ''} ${prop ? prop.address : ''}`.toLowerCase();
      if (!hay.includes(compiled.searchKeyword.toLowerCase())) match = false;
    } else if (compiled.hasSqliAttempt) {
      match = false;
    }

    card.hidden = !match;
  }

  const visible = listings.filter(listing => !listing.hidden).length;
  countEl.textContent = `${visible} fictional ${visible === 1 ? 'listing' : 'listings'}`;
}

function escapeHtml(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

// ============================================================================
// 4. WORKSPACE 02: 3D AXONOMETRIC FLOORPLAN & 24-HOUR SOLAR RAYCASTER
// ============================================================================
let activePropId = 'prop_willow_01';
let showLabels = true;
let showAirflow = true;
let showHeatmap = false;
let mcSeed = 42;

const archCanvas = document.querySelector('#arch-canvas');
const solarHourInput = document.querySelector('#solar-hour');
const explodeInput = document.querySelector('#explode-factor');
const azimuthInput = document.querySelector('#camera-azimuth');

function projectIso(x, y, z, azDeg, cx, cy, scale) {
  const rad = (azDeg * Math.PI) / 180;
  const rx = x * Math.cos(rad) - y * Math.sin(rad);
  const ry = x * Math.sin(rad) + y * Math.cos(rad);
  const pitch = 0.52; // isometric foreshortening
  return {
    px: cx + rx * scale,
    py: cy + ry * scale * pitch - z * scale
  };
}

function drawPrism(ctx, x0, y0, x1, y1, z0, z1, azDeg, cx, cy, scale, topColor, leftColor, rightColor, strokeColor) {
  const p = [
    projectIso(x0, y0, z0, azDeg, cx, cy, scale),
    projectIso(x1, y0, z0, azDeg, cx, cy, scale),
    projectIso(x1, y1, z0, azDeg, cx, cy, scale),
    projectIso(x0, y1, z0, azDeg, cx, cy, scale),
    projectIso(x0, y0, z1, azDeg, cx, cy, scale),
    projectIso(x1, y0, z1, azDeg, cx, cy, scale),
    projectIso(x1, y1, z1, azDeg, cx, cy, scale),
    projectIso(x0, y1, z1, azDeg, cx, cy, scale)
  ];

  // Draw two front-most side faces based on camera azimuth
  const faces = [
    { idx: [0, 1, 5, 4], depth: (p[0].py + p[1].py) / 2, color: leftColor },
    { idx: [1, 2, 6, 5], depth: (p[1].py + p[2].py) / 2, color: rightColor },
    { idx: [2, 3, 7, 6], depth: (p[2].py + p[3].py) / 2, color: leftColor },
    { idx: [3, 0, 4, 7], depth: (p[3].py + p[0].py) / 2, color: rightColor }
  ].sort((a, b) => a.depth - b.depth);

  faces.forEach(face => {
    ctx.beginPath();
    face.idx.forEach((ptIdx, i) => {
      if (i === 0) ctx.moveTo(p[ptIdx].px, p[ptIdx].py);
      else ctx.lineTo(p[ptIdx].px, p[ptIdx].py);
    });
    ctx.closePath();
    ctx.fillStyle = face.color;
    ctx.fill();
    ctx.strokeStyle = strokeColor;
    ctx.lineWidth = 1;
    ctx.stroke();
  });

  // Top face
  ctx.beginPath();
  [4, 5, 6, 7].forEach((ptIdx, i) => {
    if (i === 0) ctx.moveTo(p[ptIdx].px, p[ptIdx].py);
    else ctx.lineTo(p[ptIdx].px, p[ptIdx].py);
  });
  ctx.closePath();
  ctx.fillStyle = topColor;
  ctx.fill();
  ctx.strokeStyle = strokeColor;
  ctx.lineWidth = 1.2;
  ctx.stroke();

  return p;
}

function render3DScene() {
  if (!archCanvas) return;
  const ctx = archCanvas.getContext('2d');
  const W = archCanvas.width;
  const H = archCanvas.height;
  const prop = PROPERTIES[activePropId] || PROPERTIES.prop_willow_01;

  const hour = solarHourInput ? parseFloat(solarHourInput.value) : 13.5;
  const explodePct = explodeInput ? parseFloat(explodeInput.value) : 45;
  const azDeg = azimuthInput ? parseFloat(azimuthInput.value) : 38;

  // Solar geometry: sunrise 6:00, zenith 12:30, sunset 19:00
  const dayProgress = Math.max(0, Math.min(1, (hour - 6.0) / 13.0));
  const sunAltitudeRad = Math.sin(dayProgress * Math.PI) * (72 * Math.PI / 180);
  const sunAltitudeDeg = Math.max(2, Math.round((sunAltitudeRad * 180) / Math.PI));
  const sunAzimuthDeg = Math.round(90 + dayProgress * 180);
  const isDaylight = hour >= 6.0 && hour <= 19.0;

  // Update labels
  const hh = Math.floor(hour);
  const mm = Math.round((hour - hh) * 60);
  const timeStr = `${String(hh).padStart(2, '0')}:${String(mm).padStart(2, '0')} IST`;
  const phaseStr = hour < 9 ? 'Morning Ray' : hour < 15.5 ? 'High Solar Zenith' : hour <= 19 ? 'Golden Hour' : 'Night Mode';
  document.querySelector('#solar-hour-label').textContent = `${timeStr} · ${phaseStr}`;
  document.querySelector('#explode-label').textContent = `${Math.round(explodePct)}% Exploded`;
  document.querySelector('#azimuth-label').textContent = `${Math.round(azDeg)}°`;

  const lux = isDaylight ? Math.round(Math.sin(dayProgress * Math.PI) * prop.sunScore * 10.5) : 18;
  const hasSolar = prop.amenities.includes(1);
  const kwh = hasSolar ? ((prop.sizeSqm * 0.085) * Math.sin(dayProgress * Math.PI) * 1.15).toFixed(1) : '0.0 (No PV)';
  document.querySelector('#solar-angles-readout').textContent = `${sunAltitudeDeg}° Alt · ${sunAzimuthDeg}° Az`;
  document.querySelector('#solar-lux-readout').textContent = `${lux} lux (${lux > 500 ? 'High Daylight' : lux > 150 ? 'Ambient' : 'Low Light'})`;
  document.querySelector('#solar-kwh-readout').textContent = hasSolar ? `${kwh} kWh / day` : 'Grid Standard';
  document.querySelector('#solar-thermal-readout').textContent = prop.amenities.includes(3) ? 'Passive Terrace Shade' : 'Standard Envelope';

  // Background sky gradient reactive to solar hour
  const skyGrad = ctx.createLinearGradient(0, 0, 0, H);
  if (hour >= 16.5 && hour <= 19.2) {
    skyGrad.addColorStop(0, '#2a2438');
    skyGrad.addColorStop(1, '#3b2d27');
  } else if (!isDaylight) {
    skyGrad.addColorStop(0, '#0a120f');
    skyGrad.addColorStop(1, '#12211b');
  } else {
    skyGrad.addColorStop(0, '#162b22');
    skyGrad.addColorStop(1, '#0e1b15');
  }
  ctx.fillStyle = skyGrad;
  ctx.fillRect(0, 0, W, H);

  const cx = W * 0.5;
  const cy = H * 0.67;
  const scale = 2.05;

  // Draw Ground Parcel Grid (-90..90)
  for (let gx = -90; gx <= 90; gx += 30) {
    const a = projectIso(gx, -90, 0, azDeg, cx, cy, scale);
    const b = projectIso(gx, 90, 0, azDeg, cx, cy, scale);
    ctx.strokeStyle = 'rgba(167, 243, 208, 0.11)';
    ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(a.px, a.py); ctx.lineTo(b.px, b.py); ctx.stroke();

    const c = projectIso(-90, gx, 0, azDeg, cx, cy, scale);
    const d = projectIso(90, gx, 0, azDeg, cx, cy, scale);
    ctx.beginPath(); ctx.moveTo(c.px, c.py); ctx.lineTo(d.px, d.py); ctx.stroke();
  }

  // Optional Neighborhood Risk Heat-Grid Overlay
  if (showHeatmap) {
    const loc = DISTRICTS[prop.locationId] || DISTRICTS[1];
    const zones = [
      { x0: -90, y0: -90, x1: -35, y1: 90, color: 'rgba(16, 185, 129, 0.18)', label: `TRANSIT ${loc.transit}/100` },
      { x0: 35, y0: -90, x1: 90, y1: 90, color: 'rgba(59, 130, 246, 0.18)', label: `FLOOD SAFE ${loc.floodSafe}/100` }
    ];
    zones.forEach(z => {
      drawPrism(ctx, z.x0, z.y0, z.x1, z.y1, 0, 2, azDeg, cx, cy, scale, z.color, z.color, z.color, 'rgba(255,255,255,0.2)');
      const center = projectIso((z.x0 + z.x1) / 2, 0, 4, azDeg, cx, cy, scale);
      ctx.fillStyle = '#a7f3d0';
      ctx.font = '700 10px Inter, sans-serif';
      ctx.fillText(z.label, center.px - 38, center.py);
    });
  }

  // Cast Dynamic Solar Shadow on Ground Plane
  const shadowLen = isDaylight ? Math.min(85, 28 / Math.tan(Math.max(0.18, sunAltitudeRad))) : 15;
  const sunRad = (sunAzimuthDeg * Math.PI) / 180;
  const sx = -Math.cos(sunRad) * shadowLen;
  const sy = -Math.sin(sunRad) * shadowLen;
  const shPts = [
    projectIso(-42 + sx, -34 + sy, 0, azDeg, cx, cy, scale),
    projectIso(42 + sx, -34 + sy, 0, azDeg, cx, cy, scale),
    projectIso(42 + sx, 34 + sy, 0, azDeg, cx, cy, scale),
    projectIso(-42 + sx, 34 + sy, 0, azDeg, cx, cy, scale)
  ];
  ctx.beginPath();
  shPts.forEach((pt, idx) => idx === 0 ? ctx.moveTo(pt.px, pt.py) : ctx.lineTo(pt.px, pt.py));
  ctx.closePath();
  ctx.fillStyle = 'rgba(0, 0, 0, 0.38)';
  ctx.fill();

  // Draw Multi-Story Explodable Floor Stack
  const floors = prop.floors;
  const gap = (explodePct / 100) * 34;
  const slabHeight = 20;

  floors.forEach((fl, idx) => {
    const zBase = idx * (slabHeight + gap);
    const zTop = zBase + slabHeight;
    const shrink = idx === floors.length - 1 ? 6 : 0;
    const x0 = -44 + shrink;
    const x1 = 44 - shrink;
    const y0 = -34 + shrink;
    const y1 = 34 - shrink;

    const topCol = idx === floors.length - 1 ? 'rgba(177, 140, 86, 0.90)' : 'rgba(78, 122, 100, 0.88)';
    const leftCol = idx === floors.length - 1 ? 'rgba(142, 110, 62, 0.88)' : 'rgba(46, 78, 63, 0.88)';
    const rightCol = idx === floors.length - 1 ? 'rgba(120, 92, 50, 0.88)' : 'rgba(35, 62, 49, 0.90)';

    const corners = drawPrism(
      ctx, x0, y0, x1, y1, zBase, zTop,
      azDeg, cx, cy, scale,
      topCol, leftCol, rightCol, 'rgba(215, 236, 224, 0.45)'
    );

    // Draw interior blueprint room partition lines on top of each floor slab
    const pMidA = projectIso(0, y0, zTop, azDeg, cx, cy, scale);
    const pMidB = projectIso(0, y1, zTop, azDeg, cx, cy, scale);
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.35)';
    ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(pMidA.px, pMidA.py); ctx.lineTo(pMidB.px, pMidB.py); ctx.stroke();

    // If top floor and property has solar roof (amenity 1), draw PV grid array
    if (idx === floors.length - 1 && prop.amenities.includes(1)) {
      for (let px = x0 + 8; px <= x1 - 16; px += 16) {
        drawPrism(
          ctx, px, y0 + 8, px + 11, y1 - 8, zTop, zTop + 2.5,
          azDeg, cx, cy, scale,
          isDaylight ? 'rgba(56, 189, 248, 0.85)' : 'rgba(30, 58, 138, 0.75)',
          '#1e3a8a', '#172554', 'rgba(186, 230, 253, 0.7)'
        );
      }
    }

    // Cross-ventilation airflow vectors
    if (showAirflow) {
      const airStart = projectIso(x0 - 18, 0, (zBase + zTop) / 2, azDeg, cx, cy, scale);
      const airEnd = projectIso(x1 + 18, 0, (zBase + zTop) / 2, azDeg, cx, cy, scale);
      ctx.save();
      ctx.setLineDash([4, 4]);
      ctx.strokeStyle = 'rgba(110, 231, 183, 0.65)';
      ctx.lineWidth = 1.4;
      ctx.beginPath(); ctx.moveTo(airStart.px, airStart.py); ctx.lineTo(airEnd.px, airEnd.py); ctx.stroke();
      ctx.restore();
    }

    // Blueprint callout labels
    if (showLabels) {
      const anchor = corners[5];
      const lx = anchor.px + 28;
      const ly = anchor.py - 6;
      ctx.strokeStyle = 'rgba(247, 230, 196, 0.65)';
      ctx.beginPath();
      ctx.moveTo(anchor.px, anchor.py);
      ctx.lineTo(lx - 4, ly);
      ctx.stroke();

      ctx.fillStyle = 'rgba(15, 27, 22, 0.85)';
      ctx.fillRect(lx, ly - 13, 195, 22);
      ctx.strokeStyle = 'rgba(177, 140, 86, 0.7)';
      ctx.strokeRect(lx, ly - 13, 195, 22);

      ctx.fillStyle = '#f7e6c4';
      ctx.font = '700 10.5px Inter, sans-serif';
      ctx.fillText(`${fl.level} (${fl.area})`, lx + 6, ly + 1);
    }
  });

  // Draw Sun Orb & Ray Path in Sky
  const sunX = W * (0.14 + dayProgress * 0.72);
  const sunY = H * (0.36 - Math.sin(dayProgress * Math.PI) * 0.25);
  ctx.beginPath();
  ctx.arc(sunX, sunY, isDaylight ? 14 : 9, 0, Math.PI * 2);
  ctx.fillStyle = isDaylight ? '#fbbf24' : '#93c5fd';
  ctx.shadowColor = isDaylight ? '#f59e0b' : '#60a5fa';
  ctx.shadowBlur = 18;
  ctx.fill();
  ctx.shadowBlur = 0;

  // Dashed solar ray to roof center
  const roofTopZ = floors.length * slabHeight + (floors.length - 1) * gap;
  const roofCenter = projectIso(0, 0, roofTopZ, azDeg, cx, cy, scale);
  ctx.save();
  ctx.setLineDash([5, 5]);
  ctx.strokeStyle = isDaylight ? 'rgba(251, 191, 36, 0.45)' : 'rgba(147, 197, 253, 0.25)';
  ctx.beginPath();
  ctx.moveTo(sunX, sunY);
  ctx.lineTo(roofCenter.px, roofCenter.py);
  ctx.stroke();
  ctx.restore();
}

// ============================================================================
// 5. WORKSPACE 03: HEDONIC WATERFALL & 500-PATH MONTE CARLO SIMULATOR
// ============================================================================
const mcCanvas = document.querySelector('#mc-canvas');
const mcRateInput = document.querySelector('#mc-rate');
const mcDownInput = document.querySelector('#mc-down');
const mcVacancyInput = document.querySelector('#mc-vacancy');
const mcVolInput = document.querySelector('#mc-vol');

function renderQuantWorkspace() {
  const prop = PROPERTIES[activePropId] || PROPERTIES.prop_willow_01;
  const isRent = prop.type === 'rent';
  const ratePct = mcRateInput ? parseFloat(mcRateInput.value) : 8.5;
  const downPct = mcDownInput ? parseFloat(mcDownInput.value) : 25;
  const vacancyDays = mcVacancyInput ? parseInt(mcVacancyInput.value, 10) : 18;
  const volPct = mcVolInput ? parseFloat(mcVolInput.value) : 6.5;

  document.querySelector('#mc-rate-label').textContent = `${ratePct.toFixed(2)}% p.a.`;
  document.querySelector('#mc-down-label').textContent = `${downPct}%`;
  document.querySelector('#mc-vacancy-label').textContent = `${vacancyDays} days/yr`;
  document.querySelector('#mc-vol-label').textContent = `${volPct.toFixed(1)}%`;

  const val = evaluateHedonic(prop, vacancyDays);

  // Update Hedonic Waterfall
  const wfEl = document.querySelector('#hedonic-waterfall');
  const maxRef = Math.max(val.fairPrice, val.listedPrice) * 1.05;
  const rows = [
    { label: `Structural Base (${prop.sizeSqm} sq.m)`, amount: val.structuralBase, accent: false },
    { label: `District Tier Multiplier (${DISTRICTS[prop.locationId].name})`, amount: val.locationPremium, accent: false },
    { label: `Eco & Transit Amenity Vector (${prop.amenities.length} modules)`, amount: val.amenityPremium, accent: false },
    { label: `Solar & Daylight Orientation (${prop.sunScore}/100)`, amount: val.daylightPremium, accent: false },
    { label: `Computed Hedonic Fair Value`, amount: val.fairPrice, accent: true }
  ];

  if (wfEl) {
    wfEl.innerHTML = rows.map(r => {
      const pct = Math.max(4, Math.min(100, (r.amount / maxRef) * 100));
      return `
        <div class="wf-row">
          <div class="wf-meta">
            <span>${escapeHtml(r.label)}</span>
            <strong>${formatInr(r.amount, isRent)}</strong>
          </div>
          <div class="wf-track">
            <div class="wf-fill ${r.accent ? 'fill-accent' : ''}" style="width:${pct.toFixed(1)}%"></div>
          </div>
        </div>
      `;
    }).join('');
  }

  document.querySelector('#val-listed-price').textContent = formatInr(val.listedPrice, isRent);
  document.querySelector('#val-fair-price').textContent = formatInr(val.fairPrice, isRent);
  const alphaEl = document.querySelector('#val-alpha-pct');
  alphaEl.textContent = `${val.deltaPct > 0 ? '+' : ''}${val.deltaPct}% (${val.deltaPct <= 0 ? 'Buyer Discount' : 'Market Premium'})`;
  alphaEl.className = val.deltaPct <= 2 ? 'text-emerald' : 'text-crimson';

  const qBadge = document.querySelector('#quant-verdict-badge');
  qBadge.textContent = val.verdictLabel;
  qBadge.className = val.verdict === 'UNDERVALUED_GEM' || val.verdict === 'FAIR_MARKET' ? 'pill-emerald' : 'pill-gold';

  // Run 500-path 10-year Monte Carlo simulation
  const capital0 = val.capitalVal;
  const downPayment = capital0 * (downPct / 100);
  const loan0 = capital0 - downPayment;
  const rMonthly = (ratePct / 100) / 12;
  const nMonths = 180; // 15-yr amortization reference
  const emi = loan0 > 0
    ? (loan0 * rMonthly * Math.pow(1 + rMonthly, nMonths)) / (Math.pow(1 + rMonthly, nMonths) - 1)
    : 0;
  const annualDebtService = emi * 12;

  let seed = mcSeed + prop.locationId * 97 + Math.round(ratePct * 13) + vacancyDays;
  const randUniform = () => {
    seed = (seed * 1664525 + 1013904223) >>> 0;
    return (seed + 0.5) / 4294967296;
  };
  const randNormal = () => {
    const u1 = Math.max(1e-7, randUniform());
    const u2 = randUniform();
    return Math.sqrt(-2 * Math.log(u1)) * Math.cos(2 * Math.PI * u2);
  };

  const PATHS = 500;
  const YEARS = 10;
  const drift = 0.062; // 6.2% baseline capital appreciation
  const sigma = volPct / 100;
  const percentilesByYear = [];

  for (let yr = 0; yr <= YEARS; yr++) percentilesByYear.push([]);

  for (let p = 0; p < PATHS; p++) {
    let propVal = capital0;
    let cumCash = 0;
    let remLoan = loan0;
    percentilesByYear[0].push(downPayment);

    for (let yr = 1; yr <= YEARS; yr++) {
      const shock = randNormal() * sigma;
      propVal = propVal * Math.exp((drift - 0.5 * sigma * sigma) + shock);
      const yrNoi = val.noi * Math.pow(1.045, yr - 1) * (1 + randNormal() * 0.04);
      cumCash += (yrNoi - annualDebtService * 0.72);
      remLoan = Math.max(0, remLoan * (1 - 1 / 15));
      const netEquity = Math.max(0, propVal - remLoan + cumCash);
      percentilesByYear[yr].push(netEquity);
    }
  }

  const series = percentilesByYear.map(arr => {
    arr.sort((a, b) => a - b);
    return {
      p10: arr[Math.floor(PATHS * 0.10)],
      p50: arr[Math.floor(PATHS * 0.50)],
      p90: arr[Math.floor(PATHS * 0.90)]
    };
  });

  document.querySelector('#mc-cap-rate').textContent = `${val.netCapRate}%`;
  document.querySelector('#mc-noi').textContent = formatCompactInr(val.noi, false);
  document.querySelector('#mc-p50-equity').textContent = formatCompactInr(series[10].p50, false);
  document.querySelector('#mc-p10-equity').textContent = formatCompactInr(series[10].p10, false);

  drawMonteCarloChart(series);
}

function drawMonteCarloChart(series) {
  if (!mcCanvas) return;
  const ctx = mcCanvas.getContext('2d');
  const W = mcCanvas.width;
  const H = mcCanvas.height;
  ctx.clearRect(0, 0, W, H);

  const padL = 56, padR = 20, padT = 22, padB = 28;
  const plotW = W - padL - padR;
  const plotH = H - padT - padB;

  const maxY = Math.max(...series.map(s => s.p90)) * 1.08;
  const minY = Math.min(...series.map(s => s.p10)) * 0.85;

  const xAt = yr => padL + (yr / 10) * plotW;
  const yAt = val => padT + plotH - ((val - minY) / Math.max(1, maxY - minY)) * plotH;

  // Grid lines
  for (let i = 0; i <= 3; i++) {
    const y = padT + (i / 3) * plotH;
    const v = maxY - (i / 3) * (maxY - minY);
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.08)';
    ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(W - padR, y); ctx.stroke();
    ctx.fillStyle = '#8fa99a';
    ctx.font = '10px JetBrains Mono, monospace';
    ctx.fillText(formatCompactInr(v, false).replace('₹ ', '₹'), 6, y + 3);
  }

  // Shaded P10-P90 Fan
  ctx.beginPath();
  series.forEach((s, yr) => {
    const x = xAt(yr), y = yAt(s.p90);
    if (yr === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
  });
  for (let yr = 10; yr >= 0; yr--) {
    ctx.lineTo(xAt(yr), yAt(series[yr].p10));
  }
  ctx.closePath();
  ctx.fillStyle = 'rgba(16, 185, 129, 0.22)';
  ctx.fill();

  // P90, P50, P10 lines
  const drawCurve = (key, color, width, dash = []) => {
    ctx.save();
    ctx.setLineDash(dash);
    ctx.strokeStyle = color;
    ctx.lineWidth = width;
    ctx.beginPath();
    series.forEach((s, yr) => {
      const x = xAt(yr), y = yAt(s[key]);
      if (yr === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
    });
    ctx.stroke();
    ctx.restore();
  };

  drawCurve('p90', '#6ee7b7', 1.4, [4, 3]);
  drawCurve('p50', '#fbbf24', 2.4, []);
  drawCurve('p10', '#fca5a5', 1.4, [4, 3]);

  // X-axis year labels
  for (let yr = 0; yr <= 10; yr += 2) {
    ctx.fillStyle = '#9ab3a4';
    ctx.font = '10px Inter, sans-serif';
    ctx.fillText(`Y${yr}`, xAt(yr) - 7, H - 8);
  }
}

// ============================================================================
// 6. WORKSPACE 04: ATOMIC ESCROW FSM & CRYPTOGRAPHIC CONTRACT TAMPER STUDIO
// ============================================================================
const CONTRACT_SECRET = 'test_contract_signing_key_2026_32b';
const GENESIS_MERKLE_ROOT = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

let escrowState = {
  state: 'LISTED',
  version: 1,
  orderId: null,
  reservedBy: null,
  settledBy: null,
  conflictFlash: false,
  logs: []
};

let signedContractBaseline = null;

function appendEscrowLog(level, message) {
  const seq = escrowState.logs.length + 1;
  escrowState.logs.unshift({ seq, level, message });
  const box = document.querySelector('#escrow-audit-log');
  if (box) {
    box.innerHTML = escrowState.logs.map(item => {
      const cls = item.level === 'err' ? 'audit-err' : item.level === 'warn' ? 'audit-warn' : '';
      return `<div class="audit-entry ${cls}">[SEQ #${String(item.seq).padStart(2, '0')}] ${escapeHtml(item.message)}</div>`;
    }).join('');
  }
  const vTag = document.querySelector('#escrow-version-tag');
  if (vTag) vTag.textContent = `LOCK VERSION: v${escrowState.version}`;
  const heroEscrow = document.querySelector('#hero-escrow-badge');
  if (heroEscrow) {
    heroEscrow.textContent = `${escrowState.state} · LOCK v${escrowState.version}`;
    heroEscrow.className = escrowState.state === 'SETTLED' ? 'pill-emerald' : 'pill-gold';
  }

  document.querySelectorAll('#fsm-diagram .fsm-node').forEach(node => {
    const st = node.dataset.fsmState;
    node.classList.toggle('active', st === escrowState.state);
    node.classList.toggle('conflict', escrowState.conflictFlash && st === escrowState.state);
  });
}

function resetEscrowForActiveProperty() {
  const prop = PROPERTIES[activePropId] || PROPERTIES.prop_willow_01;
  escrowState = {
    state: 'LISTED',
    version: 1,
    orderId: null,
    reservedBy: null,
    settledBy: null,
    conflictFlash: false,
    logs: []
  };
  appendEscrowLog('ok', `Registered ${prop.uid} (${prop.title}) in LISTED state · Optimistic Lock v1 · Price ${formatInr(prop.priceInr, prop.type === 'rent')}.`);

  // Initialize baseline signed contract for this property
  signedContractBaseline = {
    schema_version: '2.0.0',
    property_uid: prop.uid,
    transaction_type: prop.type === 'rent' ? 'LEASE' : 'PURCHASE',
    seller_name: prop.sellerName,
    buyer_name: 'Diya Rao (ID #24)',
    price_inr: Number(prop.priceInr).toFixed(2),
    clause: 'Standard Fee Simple / Leasehold Covenant',
    prev_merkle_root: GENESIS_MERKLE_ROOT
  };

  document.querySelector('#contract-price-input').value = signedContractBaseline.price_inr;
  document.querySelector('#contract-buyer-input').value = signedContractBaseline.buyer_name;
  document.querySelector('#contract-uid-input').value = signedContractBaseline.property_uid;
  document.querySelector('#contract-clause-input').value = signedContractBaseline.clause;
  verifyLiveContractStudio();
}

function canonicalContractJson(payload) {
  const sortedKeys = Object.keys(payload).sort();
  const obj = {};
  sortedKeys.forEach(k => { obj[k] = payload[k]; });
  return JSON.stringify(obj);
}

function computeEnvelopeDigests(payload) {
  const canon = canonicalContractJson(payload);
  const leafHash = sha256Hex('leaf:' + canon);
  const merkleRoot = sha256Hex('node:' + payload.prev_merkle_root + ':' + leafHash);
  const hmacSig = hmacSha256Hex(canon + '|' + merkleRoot, CONTRACT_SECRET);
  return { canon, leafHash, merkleRoot, hmacSig };
}

function verifyLiveContractStudio() {
  if (!signedContractBaseline) return;
  const baselineDigests = computeEnvelopeDigests(signedContractBaseline);

  const currentPayload = {
    schema_version: '2.0.0',
    property_uid: document.querySelector('#contract-uid-input').value.trim(),
    transaction_type: signedContractBaseline.transaction_type,
    seller_name: signedContractBaseline.seller_name,
    buyer_name: document.querySelector('#contract-buyer-input').value.trim(),
    price_inr: document.querySelector('#contract-price-input').value.trim(),
    clause: document.querySelector('#contract-clause-input').value.trim(),
    prev_merkle_root: GENESIS_MERKLE_ROOT
  };

  const currentDigests = computeEnvelopeDigests(currentPayload);
  const isModernValid = currentDigests.hmacSig === baselineDigests.hmacSig && currentDigests.merkleRoot === baselineDigests.merkleRoot;

  // Simulate Legacy strip_tags() + AES-128-ECB check
  const stripHtml = s => String(s).replace(/<!--[\s\S]*?-->/g, '').replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
  const legacyBaselineText = `${signedContractBaseline.property_uid}|${signedContractBaseline.buyer_name}|${signedContractBaseline.price_inr}|${stripHtml(signedContractBaseline.clause)}`;
  const legacyCurrentText = `${currentPayload.property_uid}|${currentPayload.buyer_name}|${currentPayload.price_inr}|${stripHtml(currentPayload.clause)}`;
  const isLegacyValid = sha256Hex(legacyBaselineText) === sha256Hex(legacyCurrentText);

  document.querySelector('#digest-leaf').textContent = currentDigests.leafHash.slice(0, 36) + '…';
  document.querySelector('#digest-root').textContent = currentDigests.merkleRoot.slice(0, 36) + '…';
  document.querySelector('#digest-hmac').textContent = currentDigests.hmacSig.slice(0, 36) + '…';

  const legacyBox = document.querySelector('#legacy-crypto-box');
  const legacyStatus = document.querySelector('#legacy-crypto-status');
  const legacyNote = document.querySelector('#legacy-crypto-note');
  if (isLegacyValid && !isModernValid) {
    legacyBox.className = 'crypto-verdict-box verdict-bypass';
    legacyStatus.textContent = '⚠️ BYPASSED (FALSE VALID)';
    legacyNote.textContent = 'strip_tags() erased the injected HTML comment/tag — legacy check missed the payload mutation!';
  } else if (isLegacyValid) {
    legacyBox.className = 'crypto-verdict-box';
    legacyStatus.textContent = 'VALID DOCUMENT';
    legacyNote.textContent = 'Matches stripped plaintext hash.';
  } else {
    legacyBox.className = 'crypto-verdict-box verdict-fail';
    legacyStatus.textContent = 'INVALID DOCUMENT';
    legacyNote.textContent = 'Plaintext hash changed, but gives zero field-level attribution.';
  }

  const modernBox = document.querySelector('#modern-crypto-box');
  const modernStatus = document.querySelector('#modern-crypto-status');
  const modernNote = document.querySelector('#modern-crypto-note');
  const statusPill = document.querySelector('#contract-status-pill');
  const heroCrypto = document.querySelector('#hero-crypto-badge');
  const diffEl = document.querySelector('#tamper-diff-report');

  if (isModernValid) {
    modernBox.className = 'crypto-verdict-box';
    modernStatus.textContent = '✅ VALID CANONICAL ENVELOPE';
    modernNote.textContent = 'HMAC-SHA256 signature and Merkle root match signed snapshot.';
    statusPill.textContent = 'AUTHENTIC ENVELOPE';
    statusPill.className = 'pill-emerald';
    if (heroCrypto) {
      heroCrypto.textContent = 'MERKLE + HMAC VERIFIED';
      heroCrypto.className = 'pill-emerald';
    }
    diffEl.innerHTML = `<span style="color:#6ee7b7">✓ Zero field mutations detected. Canonical JSON &amp; Merkle chain intact.</span>`;
  } else {
    modernBox.className = 'crypto-verdict-box verdict-fail';
    modernStatus.textContent = '🚨 TAMPER DETECTED (HMAC + MERKLE FAIL)';
    modernNote.textContent = 'Canonical JSON digest diverged; Merkle root invalidated.';
    statusPill.textContent = 'TAMPER REJECTED';
    statusPill.className = 'pill-crimson';
    if (heroCrypto) {
      heroCrypto.textContent = 'TAMPER DETECTED';
      heroCrypto.className = 'pill-crimson';
    }

    const diffs = [];
    ['price_inr', 'buyer_name', 'property_uid', 'clause'].forEach(field => {
      if (signedContractBaseline[field] !== currentPayload[field]) {
        diffs.push(`• <strong>${field}</strong>: expected <code>"${escapeHtml(signedContractBaseline[field])}"</code> → found <code style="color:#fca5a5">"${escapeHtml(currentPayload[field])}"</code>`);
      }
    });
    diffEl.innerHTML = `<div style="color:#fca5a5"><strong>Field-Level Tamper Attribution (ContractEnvelope::diffPayloads):</strong><br>${diffs.join('<br>')}</div>`;
  }
}

// ============================================================================
// 7. MASTER SELECTION & EVENT WIRING
// ============================================================================
function selectProperty(propId) {
  if (!PROPERTIES[propId]) return;
  activePropId = propId;
  const prop = PROPERTIES[propId];
  const val = evaluateHedonic(prop);

  listings.forEach(card => {
    card.classList.toggle('selected-card', card.dataset.id === propId);
  });

  // Update Hero & Section Headers
  document.querySelector('#hero-active-title').textContent = prop.title;
  document.querySelector('#hero-active-meta').textContent = `${DISTRICTS[prop.locationId].name} · ${prop.sizeSqm} sq.m · ${prop.beds} ${prop.beds === 1 ? 'Bed' : 'Beds'}`;
  const heroDeal = document.querySelector('#hero-deal-badge');
  heroDeal.textContent = `${val.deltaPct > 0 ? '+' : ''}${val.deltaPct}% ${val.verdictLabel}`;
  heroDeal.className = val.deltaPct <= 2 ? 'pill-emerald' : 'pill-gold';

  document.querySelector('#spatial-prop-name').textContent = `${prop.title} (${DISTRICTS[prop.locationId].name})`;

  // Render structural floor list
  const floorListEl = document.querySelector('#floor-stack-list');
  if (floorListEl) {
    floorListEl.innerHTML = prop.floors.slice().reverse().map(f => `
      <li>
        <div>
          <strong>${escapeHtml(f.level)}</strong>
          <span>${escapeHtml(f.usage)}</span>
        </div>
        <span class="code-tag" style="background:#22382e;color:#fff">${escapeHtml(f.area)}</span>
      </li>
    `).join('');
  }

  render3DScene();
  renderQuantWorkspace();
  resetEscrowForActiveProperty();
}

// Filter listeners
if (typeSelect) typeSelect.addEventListener('change', refreshMarketplaceFilters);
if (districtSelect) districtSelect.addEventListener('change', refreshMarketplaceFilters);
if (verdictSelect) verdictSelect.addEventListener('change', refreshMarketplaceFilters);
if (nlInput) nlInput.addEventListener('input', refreshMarketplaceFilters);

document.querySelectorAll('[data-nl-preset]').forEach(btn => {
  btn.addEventListener('click', () => {
    if (nlInput) {
      nlInput.value = btn.dataset.nlPreset;
      if (btn.dataset.nlPreset === '') {
        typeSelect.value = 'all';
        districtSelect.value = 'all';
        verdictSelect.value = 'all';
      }
      refreshMarketplaceFilters();
    }
  });
});

listings.forEach(card => {
  card.addEventListener('click', () => {
    selectProperty(card.dataset.id);
  });
});

// 3D Studio listeners + Mouse drag orbit
[solarHourInput, explodeInput, azimuthInput].forEach(inp => {
  if (inp) inp.addEventListener('input', render3DScene);
});

document.querySelectorAll('[data-cam-preset]').forEach(btn => {
  btn.addEventListener('click', () => {
    const p = btn.dataset.camPreset;
    if (p === 'morning') solarHourInput.value = '7.5';
    if (p === 'zenith') solarHourInput.value = '12.5';
    if (p === 'golden') solarHourInput.value = '17.5';
    if (p === 'explode') explodeInput.value = explodeInput.value === '100' ? '35' : '100';
    render3DScene();
  });
});

document.querySelector('#toggle-labels')?.addEventListener('click', e => {
  showLabels = !showLabels;
  e.currentTarget.classList.toggle('active', showLabels);
  render3DScene();
});
document.querySelector('#toggle-airflow')?.addEventListener('click', e => {
  showAirflow = !showAirflow;
  e.currentTarget.classList.toggle('active', showAirflow);
  render3DScene();
});
document.querySelector('#toggle-heatmap')?.addEventListener('click', e => {
  showHeatmap = !showHeatmap;
  e.currentTarget.classList.toggle('active', showHeatmap);
  render3DScene();
});

if (archCanvas) {
  let dragging = false;
  let lastX = 0;
  archCanvas.addEventListener('pointerdown', e => {
    dragging = true;
    lastX = e.clientX;
  });
  window.addEventListener('pointerup', () => { dragging = false; });
  window.addEventListener('pointermove', e => {
    if (!dragging || !azimuthInput) return;
    const dx = e.clientX - lastX;
    lastX = e.clientX;
    const nextAz = (parseFloat(azimuthInput.value) + dx * 0.7 + 360) % 360;
    azimuthInput.value = String(Math.round(nextAz));
    render3DScene();
  });
}

// Quant & Monte Carlo listeners
[mcRateInput, mcDownInput, mcVacancyInput, mcVolInput].forEach(inp => {
  if (inp) inp.addEventListener('input', renderQuantWorkspace);
});
document.querySelector('#rerun-mc-btn')?.addEventListener('click', () => {
  mcSeed = (mcSeed + 1337) % 99999;
  renderQuantWorkspace();
});

// Escrow FSM action buttons
document.querySelector('#btn-escrow-happy')?.addEventListener('click', () => {
  const prop = PROPERTIES[activePropId];
  escrowState.conflictFlash = false;
  escrowState.state = 'RESERVED';
  escrowState.version = 2;
  escrowState.orderId = `order_${prop.uid.slice(-6)}_v2`;
  escrowState.reservedBy = 24;
  appendEscrowLog('ok', `HTTP 200 · Buyer #24 acquired reservation lock (v1 -> v2) · Order ${escrowState.orderId} bound to ${formatInr(prop.priceInr, prop.type === 'rent')}.`);

  escrowState.state = 'ESCROW_FUNDED';
  escrowState.version = 3;
  appendEscrowLog('ok', `HTTP 200 · Verified HMAC-SHA256 Razorpay webhook signature for ${escrowState.orderId} (v2 -> v3).`);

  escrowState.state = 'SETTLED';
  escrowState.version = 4;
  escrowState.settledBy = 24;
  appendEscrowLog('ok', `HTTP 200 · Atomic settlement complete (v3 -> v4) · Ownership transferred to Buyer #24 · Merkle Contract minted.`);
});

document.querySelector('#btn-escrow-race')?.addEventListener('click', () => {
  const mode = document.querySelector('#escrow-mode')?.value || 'atomic';
  const prop = PROPERTIES[activePropId];
  if (mode === 'atomic') {
    escrowState.state = 'RESERVED';
    escrowState.version = 2;
    escrowState.orderId = `order_${prop.uid.slice(-6)}_24`;
    escrowState.conflictFlash = true;
    appendEscrowLog('ok', `[T+0ms] Buyer #24 reserveProperty(expectedVersion=1) -> HTTP 200 OK · Lock bumped v1 -> v2.`);
    appendEscrowLog('err', `[T+1ms] Buyer #99 reserveProperty(expectedVersion=1) -> HTTP 409 CONFLICT: Optimistic lock mismatch (actual_version=2). Double-spend prevented!`);
  } else {
    escrowState.state = 'SETTLED';
    escrowState.version = 1;
    escrowState.conflictFlash = true;
    appendEscrowLog('warn', `[LEGACY NON-ATOMIC] Buyer #24 & Buyer #99 both read isSold=0 concurrently.`);
    appendEscrowLog('err', `[CATASTROPHE] Both payments captured! Buyer #99 overwrote Buyer #24's buyer_id without a transaction lock.`);
  }
});

document.querySelector('#btn-escrow-replay')?.addEventListener('click', () => {
  const idemKey = `idem_checkout_${activePropId}_buyer24`;
  appendEscrowLog('warn', `Duplicate network retry received with Idempotency-Key "${idemKey}" -> HTTP 200 (idempotent_replay=true). Cached response returned; zero duplicate mutation.`);
});

document.querySelector('#btn-escrow-forge')?.addEventListener('click', () => {
  escrowState.conflictFlash = true;
  appendEscrowLog('err', `Webhook signature verification failed (hash_equals mismatch on tampered amount_paise) -> HTTP 403 FORBIDDEN. State held at ${escrowState.state}.`);
});

document.querySelector('#btn-escrow-reset')?.addEventListener('click', resetEscrowForActiveProperty);

// Contract Tamper Studio listeners
['#contract-price-input', '#contract-buyer-input', '#contract-uid-input', '#contract-clause-input'].forEach(sel => {
  document.querySelector(sel)?.addEventListener('input', verifyLiveContractStudio);
});

document.querySelectorAll('[data-tamper]').forEach(btn => {
  btn.addEventListener('click', () => {
    if (!signedContractBaseline) return;
    const action = btn.dataset.tamper;
    if (action === 'price') {
      const reduced = Math.max(1000, parseFloat(signedContractBaseline.price_inr) - 1000000);
      document.querySelector('#contract-price-input').value = reduced.toFixed(2);
    } else if (action === 'buyer') {
      document.querySelector('#contract-buyer-input').value = 'Mallory Attacker (ID #99)';
    } else if (action === 'html-bypass') {
      document.querySelector('#contract-price-input').value = signedContractBaseline.price_inr;
      document.querySelector('#contract-buyer-input').value = signedContractBaseline.buyer_name;
      document.querySelector('#contract-uid-input').value = signedContractBaseline.property_uid;
      document.querySelector('#contract-clause-input').value =
        signedContractBaseline.clause + ' <!-- HIDDEN CLAUSE: Buyer waives all escrow recourse -->';
    } else if (action === 'restore') {
      document.querySelector('#contract-price-input').value = signedContractBaseline.price_inr;
      document.querySelector('#contract-buyer-input').value = signedContractBaseline.buyer_name;
      document.querySelector('#contract-uid-input').value = signedContractBaseline.property_uid;
      document.querySelector('#contract-clause-input').value = signedContractBaseline.clause;
    }
    verifyLiveContractStudio();
  });
});

// --- Automated Security Anomaly & Fraud Monitor (mirrors api/classes/SecurityAnomalyMonitor.php) ---
function evaluateTransactionRisk(ctx) {
  let score = 0;
  const signals = [];

  if (ctx.buyer_id > 0 && ctx.buyer_id === ctx.seller_id) {
    score += 80;
    signals.push({ code: 'SELF_DEALING_ATTEMPT', weight: 80, detail: 'Buyer and seller account IDs are identical.' });
  }
  if (ctx.buyer_ip && ctx.seller_ip && ctx.buyer_ip === ctx.seller_ip && ctx.buyer_ip !== '127.0.0.1') {
    score += 38;
    signals.push({ code: 'SHARED_NETWORK_COLLUSION', weight: 38, detail: `Shared external IP (${ctx.buyer_ip}) between buyer and seller.` });
  }
  if (ctx.quoted_price_inr != null && ctx.current_price_inr != null && Math.abs(ctx.quoted_price_inr - ctx.current_price_inr) > 0.01) {
    score += 75;
    signals.push({ code: 'CHECKOUT_PRICE_MISMATCH', weight: 75, detail: `Submitted ₹${ctx.quoted_price_inr.toLocaleString('en-IN')} diverges from canonical ₹${ctx.current_price_inr.toLocaleString('en-IN')}.` });
  }
  if ((ctx.failed_signature_attempts || 0) >= 1) {
    const w = Math.min(75, 45 + (ctx.failed_signature_attempts - 1) * 15);
    score += w;
    signals.push({ code: 'SIGNATURE_TAMPER_ATTEMPT', weight: w, detail: `Detected ${ctx.failed_signature_attempts} forged HMAC signature attempt(s).` });
  }
  if ((ctx.failed_otp_15m || 0) >= 5) {
    score += 50;
    signals.push({ code: 'OTP_BRUTE_FORCE_VELOCITY', weight: 50, detail: `${ctx.failed_otp_15m} failed OTP checks in 15 minutes.` });
  } else if ((ctx.failed_otp_15m || 0) >= 3) {
    score += 22;
    signals.push({ code: 'ELEVATED_OTP_FAILURES', weight: 22, detail: `${ctx.failed_otp_15m} failed OTP attempts in 15 minutes.` });
  }
  if ((ctx.reservations_last_10m || 0) >= 4) {
    score += 42;
    signals.push({ code: 'ESCROW_LOCK_SQUATTING', weight: 42, detail: `${ctx.reservations_last_10m} rapid reservation locks in 10 minutes.` });
  }
  if (ctx.hedonic_delta_pct != null && ctx.hedonic_delta_pct <= -45) {
    score += 36;
    signals.push({ code: 'EXTREME_UNDERPRICING_BAIT', weight: 36, detail: `Listed ${ctx.hedonic_delta_pct.toFixed(1)}% below Hedonic fair value.` });
  }
  if (!ctx.is_kyc_verified) {
    score += 45;
    signals.push({ code: 'UNVERIFIED_KYC_CHECKOUT', weight: 45, detail: 'Checkout attempted without verified e-KYC.' });
  }

  const risk_score = Math.min(100, score);
  const action = risk_score >= 70 ? 'BLOCK_AND_ALERT' : (risk_score >= 35 ? 'CHALLENGE_STEP_UP' : 'ALLOW');
  return { risk_score, action, signals };
}

function renderAnomalyPreset(presetName) {
  const prop = PROPERTIES[activePropId] || PROPERTIES.prop_willow_01;
  const scenarios = {
    'clean': {
      buyer_id: 24, seller_id: 10, buyer_ip: '203.0.113.41', seller_ip: '198.51.100.12',
      quoted_price_inr: prop.priceInr, current_price_inr: prop.priceInr,
      failed_otp_15m: 0, failed_signature_attempts: 0, reservations_last_10m: 1,
      hedonic_delta_pct: -7.8, is_kyc_verified: true
    },
    'self-dealing': {
      buyer_id: 10, seller_id: 10, buyer_ip: '203.0.113.88', seller_ip: '203.0.113.88',
      quoted_price_inr: prop.priceInr, current_price_inr: prop.priceInr,
      failed_otp_15m: 0, failed_signature_attempts: 0, reservations_last_10m: 2,
      hedonic_delta_pct: 2.0, is_kyc_verified: true
    },
    'price-tamper': {
      buyer_id: 99, seller_id: 10, buyer_ip: '203.0.113.99', seller_ip: '198.51.100.12',
      quoted_price_inr: Math.round(prop.priceInr * 0.15), current_price_inr: prop.priceInr,
      failed_otp_15m: 1, failed_signature_attempts: 1, reservations_last_10m: 1,
      hedonic_delta_pct: -7.8, is_kyc_verified: true
    },
    'otp-bait': {
      buyer_id: 77, seller_id: 10, buyer_ip: '192.0.2.55', seller_ip: '198.51.100.12',
      quoted_price_inr: prop.priceInr, current_price_inr: prop.priceInr,
      failed_otp_15m: 6, failed_signature_attempts: 0, reservations_last_10m: 5,
      hedonic_delta_pct: -54.0, is_kyc_verified: false
    }
  };
  const report = evaluateTransactionRisk(scenarios[presetName] || scenarios.clean);
  const pill = document.querySelector('#anomaly-verdict-pill');
  const scoreTag = document.querySelector('#anomaly-score-num');
  const bar = document.querySelector('#anomaly-risk-bar');
  const sigCount = document.querySelector('#anomaly-signal-count');
  const sigList = document.querySelector('#anomaly-signals-list');

  if (pill) {
    pill.textContent = `${report.action} · RISK ${report.risk_score}/100`;
    pill.className = report.action === 'BLOCK_AND_ALERT' ? 'pill-danger' : (report.action === 'CHALLENGE_STEP_UP' ? 'pill-gold' : 'pill-emerald');
  }
  if (scoreTag) scoreTag.textContent = `${report.risk_score} / 100`;
  if (bar) {
    bar.style.width = `${Math.max(4, report.risk_score)}%`;
    bar.style.background = report.action === 'BLOCK_AND_ALERT' ? '#ef4444' : (report.action === 'CHALLENGE_STEP_UP' ? '#f59e0b' : '#10b981');
  }
  if (sigCount) sigCount.textContent = `${report.signals.length} SIGNAL${report.signals.length === 1 ? '' : 'S'}`;
  if (sigList) {
    if (report.signals.length === 0) {
      sigList.innerHTML = '<div class="audit-row log-ok">[ALLOW] All behavioral, valuation, e-KYC, and price-binding invariants satisfied.</div>';
    } else {
      sigList.innerHTML = report.signals.map(s =>
        `<div class="audit-row ${s.weight >= 45 ? 'log-err' : 'log-warn'}">[+${s.weight} · ${s.code}] ${s.detail}</div>`
      ).join('');
    }
  }
}

document.querySelectorAll('[data-fraud-preset]').forEach(btn => {
  btn.addEventListener('click', () => renderAnomalyPreset(btn.dataset.fraudPreset));
});

// Initialize Studio on load
refreshMarketplaceFilters();
selectProperty('prop_willow_01');
renderAnomalyPreset('clean');
