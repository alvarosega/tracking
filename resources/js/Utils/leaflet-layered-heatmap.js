import L from 'leaflet';

/**
 * Convierte un color HEX (#RRGGBB) a [r, g, b].
 */
function parseHexRgb(hex) {
  let clean = String(hex || '#94A3B8').replace('#', '').trim();
  if (clean.length === 3) {
    clean = clean.split('').map(c => c + c).join('');
  }
  const num = parseInt(clean, 16);
  if (Number.isNaN(num)) return [148, 163, 184];
  return [(num >> 16) & 255, (num >> 8) & 255, num & 255];
}

/**
 * Crea un sello radial Gaussiano suave para fundir puntos del mismo rango en una nube térmica continua.
 */
function crearSelloRadial(radius) {
  const size = Math.ceil(radius * 2);
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');
  const grad = ctx.createRadialGradient(radius, radius, 0, radius, radius, radius);
  grad.addColorStop(0.0, 'rgba(0, 0, 0, 0.72)');
  grad.addColorStop(0.35, 'rgba(0, 0, 0, 0.48)');
  grad.addColorStop(0.70, 'rgba(0, 0, 0, 0.16)');
  grad.addColorStop(1.0, 'rgba(0, 0, 0, 0.0)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, size, size);
  return canvas;
}

/**
 * Capa de Mapa de Calor por Rangos Coherentes para Leaflet.
 *
 * Cada rango (ej. Gris -> Azul -> Verde -> Naranja -> Rojo) se funde en su propia nube térmica
 * continua sin que la acumulación de puntos de un rango bajo mute artificialmente a un rango superior.
 * Luego se componen en estricto orden de abajo hacia arriba (menor a mayor valor).
 */
export const LayeredHeatmapLayer = L.Layer.extend({
  initialize(capas = [], options = {}) {
    this._capas = capas; // [{ color, opacity, radius, points: [[lat, lng], ...] }]
    L.setOptions(this, options);
    this._stampCache = {};
  },

  setCapas(capas) {
    this._capas = capas || [];
    this._redraw();
    return this;
  },

  onAdd(map) {
    this._map = map;
    if (!this._canvas) {
      this._initCanvas();
    }
    map.getPanes().overlayPane.appendChild(this._canvas);
    map.on('moveend', this._reset, this);
    if (map.options.zoomAnimation && L.Browser.any3d) {
      map.on('zoomanim', this._animateZoom, this);
    }
    this._reset();
  },

  onRemove(map) {
    if (this._canvas && this._canvas.parentNode) {
      this._canvas.parentNode.removeChild(this._canvas);
    }
    map.off('moveend', this._reset, this);
    if (map.options.zoomAnimation && L.Browser.any3d) {
      map.off('zoomanim', this._animateZoom, this);
    }
  },

  _initCanvas() {
    const canvas = L.DomUtil.create('canvas', 'leaflet-layered-heatmap leaflet-layer');
    const originProp = L.DomUtil.testProp(['transformOrigin', 'WebkitTransformOrigin', 'msTransformOrigin']);
    if (originProp) {
      canvas.style[originProp] = '50% 50%';
    }
    canvas.style.pointerEvents = 'none';
    const size = this._map.getSize();
    canvas.width = size.x;
    canvas.height = size.y;
    const animated = this._map.options.zoomAnimation && L.Browser.any3d;
    L.DomUtil.addClass(canvas, `leaflet-zoom-${animated ? 'animated' : 'hide'}`);
    this._canvas = canvas;
    this._ctx = canvas.getContext('2d');

    this._offscreen = document.createElement('canvas');
    this._offscreen.width = size.x;
    this._offscreen.height = size.y;
    this._offCtx = this._offscreen.getContext('2d', { willReadFrequently: true });
  },

  _getStamp(radius) {
    const r = Math.max(8, Math.round(radius));
    if (!this._stampCache[r]) {
      this._stampCache[r] = crearSelloRadial(r);
    }
    return this._stampCache[r];
  },

  _reset() {
    if (!this._map || !this._canvas) return;
    const topLeft = this._map.containerPointToLayerPoint([0, 0]);
    L.DomUtil.setPosition(this._canvas, topLeft);

    const size = this._map.getSize();
    if (this._canvas.width !== size.x || this._canvas.height !== size.y) {
      this._canvas.width = size.x;
      this._canvas.height = size.y;
      this._offscreen.width = size.x;
      this._offscreen.height = size.y;
    }
    this._redraw();
  },

  _redraw() {
    if (!this._map || !this._ctx || !this._offCtx) return;

    const w = this._canvas.width;
    const h = this._canvas.height;
    this._ctx.clearRect(0, 0, w, h);

    if (w === 0 || h === 0 || !this._capas.length) return;

    const zoom = this._map.getZoom();
    // Escala suave del radio según zoom para mantener nubes continuas al alejar y precisas al acercar
    const zoomFactor = Math.max(0.7, Math.min(1.45, 0.75 + (zoom - 11) * 0.12));

    for (const capa of this._capas) {
      const pts = capa.points;
      if (!pts || pts.length === 0) continue;

      const baseRadius = (capa.radius || 28) * zoomFactor;
      const r = Math.max(12, Math.round(baseRadius));
      const stamp = this._getStamp(r);
      const [cr, cg, cb] = parseHexRgb(capa.color);
      const maxOpacity = Math.max(0.15, Math.min(0.95, capa.opacity ?? 0.80));

      this._offCtx.clearRect(0, 0, w, h);

      let dibujados = 0;
      for (let i = 0; i < pts.length; i++) {
        const pt = this._map.latLngToContainerPoint(pts[i]);
        if (pt.x < -r || pt.y < -r || pt.x > w + r || pt.y > h + r) continue;
        this._offCtx.drawImage(stamp, pt.x - r, pt.y - r);
        dibujados++;
      }

      if (dibujados === 0) continue;

      // Colorear la nube de este rango preservando bordes suaves difuminados
      const img = this._offCtx.getImageData(0, 0, w, h);
      const data = img.data;
      for (let i = 0; i < data.length; i += 4) {
        const a = data[i + 3];
        if (a > 0) {
          // Curva gamma suave para que las nubes se vean cálidas, definidas y sin bordes cortados
          const norm = a / 255;
          const boosted = Math.min(1, Math.pow(norm, 0.72));
          data[i] = cr;
          data[i + 1] = cg;
          data[i + 2] = cb;
          data[i + 3] = Math.round(boosted * 255 * maxOpacity);
        }
      }
      this._offCtx.putImageData(img, 0, 0);

      // Superponer esta capa sobre las inferiores (Gris -> Azul -> Verde -> Naranja -> Rojo)
      this._ctx.drawImage(this._offscreen, 0, 0);
    }
  },

  _animateZoom(e) {
    const scale = this._map.getZoomScale(e.zoom);
    const offset = this._map._getCenterOffset(e.center)._multiplyBy(-scale).subtract(this._map._getMapPanePos());
    L.DomUtil.setTransform(this._canvas, offset, scale);
  },
});

export function createLayeredHeatmap(capas, options) {
  return new LayeredHeatmapLayer(capas, options);
}
