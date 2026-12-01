/**
 * Phase 5 Engineering Tools & Compare Page Interactions:
 * - Compare table "Chỉ hiện thông số khác biệt" toggle
 * - Client-side calculators (/tools):
 *   1. Resistor Color Code (4-band / 5-band)
 *   2. LED Current-Limiting Resistor
 *   3. Voltage Divider
 *   4. Capacitor Unit Converter (pF / nF / uF)
 */
const COLOR_DIGITS = {
    black: 0,
    brown: 1,
    red: 2,
    orange: 3,
    yellow: 4,
    green: 5,
    blue: 6,
    violet: 7,
    grey: 8,
    white: 9,
};

const COLOR_MULT = {
    black: 1,
    brown: 10,
    red: 100,
    orange: 1e3,
    yellow: 1e4,
    green: 1e5,
    blue: 1e6,
    violet: 1e7,
    gold: 0.1,
    silver: 0.01,
};

const COLOR_TOL = {
    brown: '±1%',
    red: '±2%',
    green: '±0.5%',
    blue: '±0.25%',
    violet: '±0.1%',
    gold: '±5%',
    silver: '±10%',
};

function formatOhms(ohms) {
    if (!Number.isFinite(ohms) || ohms < 0) return '—';
    if (ohms >= 1e6) return `${+(ohms / 1e6).toFixed(3)} MΩ`;
    if (ohms >= 1e3) return `${+(ohms / 1e3).toFixed(3)} kΩ`;
    return `${+ohms.toFixed(3)} Ω`;
}

function searchQueryOhms(ohms) {
    if (!Number.isFinite(ohms) || ohms <= 0) return 'resistor';
    if (ohms >= 1e6) return `${+(ohms / 1e6).toFixed(2)}M`;
    if (ohms >= 1e3) return `${+(ohms / 1e3).toFixed(2)}k`;
    return `${Math.round(ohms)}R`;
}

export function initTools(root = document) {
    const ac = new AbortController();

    // 1. Compare "Differences Only" toggle
    const diffToggle = root.querySelector('[data-compare-diff-toggle]');
    if (diffToggle) {
        const applyDiffFilter = () => {
            const onlyDiff = diffToggle.checked;
            root.querySelectorAll('[data-compare-row]').forEach((row) => {
                const isSame = row.dataset.compareSame === 'true';
                row.classList.toggle('hidden', onlyDiff && isSame);
            });
        };
        diffToggle.addEventListener('change', applyDiffFilter, { signal: ac.signal });
        applyDiffFilter();
    }

    // 2. Resistor Color Code Calculator
    const resCalc = root.querySelector('[data-calc-resistor]');
    if (resCalc) {
        const updateResistor = () => {
            const bands = resCalc.querySelector('[data-res-bands]')?.value || '4';
            const b1 = COLOR_DIGITS[resCalc.querySelector('[data-res-b1]')?.value] ?? 1;
            const b2 = COLOR_DIGITS[resCalc.querySelector('[data-res-b2]')?.value] ?? 0;
            const b3Wrap = resCalc.querySelector('[data-res-b3-wrap]');
            const b3 = COLOR_DIGITS[resCalc.querySelector('[data-res-b3]')?.value] ?? 0;
            const mult = COLOR_MULT[resCalc.querySelector('[data-res-mult]')?.value] ?? 100;
            const tol = COLOR_TOL[resCalc.querySelector('[data-res-tol]')?.value] ?? '±5%';

            if (b3Wrap) b3Wrap.classList.toggle('hidden', bands !== '5');

            const digits = bands === '5' ? b1 * 100 + b2 * 10 + b3 : b1 * 10 + b2;
            const ohms = digits * mult;

            const outEl = resCalc.querySelector('[data-res-output]');
            const linkEl = resCalc.querySelector('[data-res-search-link]');
            if (outEl) outEl.textContent = `${formatOhms(ohms)} ${tol}`;
            if (linkEl) linkEl.href = `/search?q=${encodeURIComponent(searchQueryOhms(ohms))}`;
        };

        resCalc.addEventListener('change', updateResistor, { signal: ac.signal });
        updateResistor();
    }

    // 3. LED Current-Limiting Resistor Calculator
    const ledCalc = root.querySelector('[data-calc-led]');
    if (ledCalc) {
        const updateLed = () => {
            const vs = parseFloat(ledCalc.querySelector('[data-led-vs]')?.value || '5');
            const vf = parseFloat(ledCalc.querySelector('[data-led-vf]')?.value || '2');
            const ifMa = parseFloat(ledCalc.querySelector('[data-led-if]')?.value || '20');
            const outR = ledCalc.querySelector('[data-led-r]');
            const outP = ledCalc.querySelector('[data-led-p]');
            const linkEl = ledCalc.querySelector('[data-led-search-link]');

            if (!(vs > vf) || !(ifMa > 0)) {
                if (outR) outR.textContent = 'Vs phải > Vf và If > 0';
                if (outP) outP.textContent = '—';
                return;
            }

            const currentA = ifMa / 1000;
            const rOhms = (vs - vf) / currentA;
            const powerW = (vs - vf) * currentA;

            if (outR) outR.textContent = formatOhms(rOhms);
            if (outP) outP.textContent = `${(powerW * 1000).toFixed(1)} mW (chọn >= ${powerW <= 0.125 ? '0.25W' : '0.5W'})`;
            if (linkEl) linkEl.href = `/search?q=${encodeURIComponent(searchQueryOhms(rOhms))}`;
        };

        ledCalc.addEventListener('input', updateLed, { signal: ac.signal });
        updateLed();
    }

    // 4. Voltage Divider Calculator
    const divCalc = root.querySelector('[data-calc-divider]');
    if (divCalc) {
        const updateDivider = () => {
            const vin = parseFloat(divCalc.querySelector('[data-div-vin]')?.value || '12');
            const r1 = parseFloat(divCalc.querySelector('[data-div-r1]')?.value || '10000');
            const r2 = parseFloat(divCalc.querySelector('[data-div-r2]')?.value || '10000');
            const outV = divCalc.querySelector('[data-div-vout]');
            const linkEl = divCalc.querySelector('[data-div-search-link]');

            if (!(r1 >= 0 && r2 >= 0 && r1 + r2 > 0)) {
                if (outV) outV.textContent = 'R1 + R2 phải > 0';
                return;
            }

            const vout = (vin * r2) / (r1 + r2);
            if (outV) outV.textContent = `${vout.toFixed(3)} V`;
            if (linkEl) linkEl.href = `/search?q=${encodeURIComponent(searchQueryOhms(r2))}`;
        };

        divCalc.addEventListener('input', updateDivider, { signal: ac.signal });
        updateDivider();
    }

    // 5. Capacitor Unit Converter (pF / nF / uF)
    const capCalc = root.querySelector('[data-calc-cap]');
    if (capCalc) {
        const updateCap = () => {
            const val = parseFloat(capCalc.querySelector('[data-cap-val]')?.value || '100');
            const unit = capCalc.querySelector('[data-cap-unit]')?.value || 'nF';
            const outPf = capCalc.querySelector('[data-cap-pf]');
            const outNf = capCalc.querySelector('[data-cap-nf]');
            const outUf = capCalc.querySelector('[data-cap-uf]');
            const linkEl = capCalc.querySelector('[data-cap-search-link]');

            if (!Number.isFinite(val) || val < 0) return;

            let pf = val;
            if (unit === 'nF') pf = val * 1000;
            if (unit === 'uF') pf = val * 1e6;

            const nf = pf / 1000;
            const uf = pf / 1e6;

            if (outPf) outPf.textContent = `${+pf.toFixed(6)} pF`;
            if (outNf) outNf.textContent = `${+nf.toFixed(6)} nF`;
            if (outUf) outUf.textContent = `${+uf.toFixed(6)} µF`;
            if (linkEl) linkEl.href = `/search?q=${encodeURIComponent(`${val}${unit}`)}`;
        };

        capCalc.addEventListener('input', updateCap, { signal: ac.signal });
        capCalc.addEventListener('change', updateCap, { signal: ac.signal });
        updateCap();
    }

    return () => ac.abort();
}
