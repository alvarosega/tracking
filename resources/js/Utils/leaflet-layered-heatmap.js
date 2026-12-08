import L from 'leaflet';

/**
 * Construye una tabla de búsqueda (LUT de 256 entradas RGBA) para el espectro térmico clásico:
 * Transparente -> Azul -> Cian -> Verde -> Amarillo -> Naranja -> Rojo -> Carmesí.
 */
function crearLutTermica() {
  const c = document.createElement('canvas');
  c.width = 256;
  c.height = 1;
  const ctx = c.getContext('2d');
  const grad = ctx.createLinearGradient(0, 0, 256, 0);
  grad.addColorStop(0.00, 'rgba(37, 99, 235, 0)');
  grad.addColorStop(0.14, 'rgba(37, 99, 235, 0.72)');   // Azul (Bajo: 1 - 150 Bs)
  grad.addColorStop(0.32, 'rgba(6, 182, 212, 0.80)');   // Cian
  grad.addColorStop(0.50, 'rgba(22, 163, 74, 0.86)');   // Verde (Medio-Bajo: 151 - 499 Bs)
  grad.addColorStop(0.66, 'rgba(250, 204, 21, 0.90)');  // Amarillo
  grad.addColorStop(0.80, 'rgba(249, 115, 22, 0.93)');  // Naranja (Medio-Alto: 500 - 1.000 Bs)
  grad.addColorStop(0.93, 'rgba(239, 68, 68, 0.96)');   // Rojo (Alto: > 1.000 Bs)
  grad.addColorStop(1.00, 'rgba(185, 28, 28, 0.98)');   // Carmesí núcleo
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, 256, 1);
  return ctx.getImageData(0, 0, 256, 1).data;
}

/**
 * Construye una LUT gris suave para los clientes con valor 0 (Sin Venta).
 */
function crearLutGris() {
  const c = document.createElement('canvas');
  c.width = 256;
  c.height = 1;
  const ctx = c.getContext('2d');
  const grad = ctx.createLinearGradient(0, 0, 256, 0);
  grad.addColorStop(0.00, 'rgba(148, 163, 184, 0)');
  grad.addColorStop(0.25, 'rgba(148, 163, 184, 0.34)');
  grad.addColorStop(0.65, 'rgba(100, 116, 139, 0.52)');
  grad.addColorStop(1.00, 'rgba(71, 85, 105, 0.64)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, 256, 1);
  return ctx.getImageData(0, 0, 256, 1).data;
}

/**
 * Crea un sello Gaussiano en escala de grises (RGB = 0..255 en negro/blanco) con pico `peak` (0..255).
 * Al dibujarse con `globalCompositeOperation = 'lighten'`, cada píxel toma el MÁXIMO (no la suma),
 * evitando que varios puntos azules se sumen y se vuelvan rojos, pero conservando contornos térmicos reales.
 */
function crearSelloGaussiano(radius, peak255) {
  const size = Math.ceil(radius * 2);
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');

  // Fondo negro (valor 0 para lighten)
  ctx.fillStyle = 'rgb(0,0,0)';
  ctx.fillRect(0, 0, size, size);

  const grad = ctx.createRadialGradient(radius, radius, 0, radius, radius, radius);
  const stops = [0.0, 0.18, 0.36, 0.54, 0.72, 0.88, 1.0];
  for (const s of stops) {
    // Decaimiento Gaussiano suave e^(-3.2 * s^2)
    const g = s === 1.0 ? 0 : Math.round(peak255 * Math.exp(-3.2 * s * s));
    grad.addColorStop(s, `rgb(${g},${g},${g})`);
  }

  ctx.fillStyle = grad;
  ctx.beginPath();
  ctx.arc(radius, radius, radius, 0, Math.PI * 2);
  ctx.fill();
  return canvas;
}

/**
 * Mapa de Calor Térmico Real (Campo MAX Gaussiano) para Leaflet.
 *
 * - Dibuja los puntos en 0 (Sin Venta) como una base difusa gris suave.
 * - Dibuja todos los puntos con venta (> 0) en un campo térmico continuo usando `lighten` (MAX),
 *   de modo que cada punto caliente forma contornos orgánicos (Rojo -> Naranja -> Amarillo -> Verde -> Azul)
 *   pero los puntos de un rango bajo NUNCA se suman para volverse rojos.
 */
export const ThermalFieldHeatmapLayer = L.Layer.extend({
  initialize(puntosTermicos = [], puntosCero = [], options = {}) {
    this._puntosTermicos = puntosTermicos; // [[lat, lng, temp01], ...]
    this._puntosCero = puntosCero;         // [[lat, lng], ...]
    L.setOptions(this, {
      radius: 38,
      zeroRadius: 28,
      ...options,
    });
    this._stampCache = {};
    this._lutTermica = crearLutTermica();
    this._lutGris = crearLutGris();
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
    const canvas = L.DomUtil.create('canvas', 'leaflet-thermal-heatmap leaflet-layer');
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

    this._buf = document.createElement('canvas');
    this._buf.width = size.x;
    this._buf.height = size.y;
    this._bufCtx = this._buf.getContext('2d', { willReadFrequently: true });
  },

  _getStamp(radius, peak255) {
    // Cuantizar peak en pasos de 8 para reutilizar sellos en caché y mantener 60fps
    const qPeak = Math.max(8, Math.min(255, Math.round(peak255 / 8) * 8));
    const r = Math.max(12, Math.round(radius));
    const key = `${r}_${qPeak}`;
    if (!this._stampCache[key]) {
      this._stampCache[key] = crearSelloGaussiano(r, qPeak);
    }
    return this._stampCache[key];
  },

  _reset() {
    if (!this._map || !this._canvas) return;
    const topLeft = this._map.containerPointToLayerPoint([0, 0]);
    L.DomUtil.setPosition(this._canvas, topLeft);

    const size = this._map.getSize();
    if (this._canvas.width !== size.x || this._canvas.height !== size.y) {
      this._canvas.width = size.x;
      this._canvas.height = size.y;
      this._buf.width = size.x;
      this._buf.height = size.y;
    }
    this._redraw();
  },

  _renderizarCampo(puntos, radius, lut, esGris = false) {
    const w = this._canvas.width;
    const h = this._canvas.height;
    const bCtx = this._bufCtx;

    bCtx.globalCompositeOperation = 'source-over';
    bCtx.fillStyle = 'rgb(0,0,0)';
    bCtx.fillRect(0, 0, w, h);

    // MAX-blending nativo en Canvas 2D: conserva contornos térmicos sin saturar rangos bajos
    bCtx.globalCompositeOperation = 'lighten';

    const r = Math.max(14, Math.round(radius));
    let dibujados = 0;

    for (let i = 0; i < puntos.length; i++) {
      const p = puntos[i];
      const pt = this._map.latLngToContainerPoint([p[0], p[1]]);
      if (pt.x < -r || pt.y < -r || pt.x > w + r || pt.y > h + r) continue;

      const peak = esGris ? 220 : Math.round(Math.max(0.08, Math.min(1.0, p[2] || 0.2)) * 255);
      const stamp = this._getStamp(r, peak);
      bCtx.drawImage(stamp, pt.x - r, pt.y - r);
      dibujados++;
    }

    if (dibujados === 0) return;

    const img = bCtx.getImageData(0, 0, w, h);
    const data = img.data;
    for (let i = 0; i < data.length; i += 4) {
      const temp = data[i]; // R = G = B = temperatura máxima en este píxel (0..255)
      if (temp > 5) {
        const idx = temp * 4;
        data[i] = lut[idx];
        data[i + 1] = lut[idx + 1];
        data[i + 2] = lut[idx + 2];
        data[i + 3] = lut[idx + 3];
      } else {
        data[i + 3] = 0;
      }
    }
    bCtx.putImageData(img, 0, 0);

    this._ctx.drawImage(this._buf, 0, 0);
  },

  _redraw() {
    if (!this._map || !this._ctx || !this._bufCtx) return;

    const w = this._canvas.width;
    const h = this._canvas.height;
    this._ctx.clearRect(0, 0, w, h);
    if (w === 0 || h === 0) return;

    const zoom = this._map.getZoom();
    const zoomFactor = Math.max(0.75, Math.min(1.6, 0.85 + (zoom - 12) * 0.14));

    // 1. Base gris difusa para clientes con 0 Bs (Sin Venta)
    if (this._puntosCero && this._puntosCero.length > 0) {
      this._renderizarCampo(this._puntosCero, this.options.zeroRadius * zoomFactor, this._lutGris, true);
    }

    // 2. Campo térmico continuo (Azul -> Cian -> Verde -> Amarillo -> Naranja -> Rojo) encima
    if (this._puntosTermicos && this._puntosTermicos.length > 0) {
      this._renderizarCampo(this._puntosTermicos, this.options.radius * zoomFactor, this._lutTermica, false);
    }
  },

  _animateZoom(e) {
    const scale = this._map.getZoomScale(e.zoom);
    const offset = this._map._getCenterOffset(e.center)._multiplyBy(-scale).subtract(this._map._getMapPanePos());
    L.DomUtil.setTransform(this._canvas, offset, scale);
  },
});

export function createThermalFieldHeatmap(puntosTermicos, puntosCero, options) {
  return new ThermalFieldHeatmapLayer(puntosTermicos, puntosCero, options);
}
