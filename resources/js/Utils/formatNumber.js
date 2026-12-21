const formatterCache = new Map();

function getFormatter(options) {
    const key = options ? JSON.stringify(options) : '__default__';
    let fmt = formatterCache.get(key);
    if (!fmt) {
        fmt = new Intl.NumberFormat('en-US', options || undefined);
        formatterCache.set(key, fmt);
    }
    return fmt;
}

/**
 * Formatea un número usando punto decimal (.) y espacio simple ( ) como separador de miles,
 * sin comas en ningún caso.
 */
export function formatNumber(value, options) {
    const num = Number(value);
    if (!Number.isFinite(num)) {
        return String(num);
    }
    const normalized = Object.is(num, -0) ? 0 : num;
    const fmt = getFormatter(options);
    return fmt
        .formatToParts(normalized)
        .map((part) => {
            if (part.type === 'group') return ' ';
            if (part.type === 'decimal') return '.';
            return part.value;
        })
        .join('');
}

/**
 * Instala el formato numérico global del proyecto en Number.prototype.toLocaleString
 * (punto decimal y espacio como separador de miles, sin comas) sin afectar Date.prototype.
 */
export function installGlobalNumberFormat() {
    if (Number.prototype.__globalSpaceDotFormatInstalled) {
        return;
    }

    const nativeToLocaleString = Number.prototype.toLocaleString;

    Object.defineProperty(Number.prototype, 'toLocaleString', {
        configurable: true,
        writable: true,
        value: function toLocaleString(_locales, options) {
            try {
                return formatNumber(this.valueOf(), options);
            } catch {
                return nativeToLocaleString.call(this, _locales, options);
            }
        },
    });

    Object.defineProperty(Number.prototype, '__globalSpaceDotFormatInstalled', {
        value: true,
        enumerable: false,
    });
}
