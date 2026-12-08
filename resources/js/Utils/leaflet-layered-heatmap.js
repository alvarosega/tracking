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
 * Construye una LUT de 256 colores RGB a partir de los colores exactos de la leyenda
 * ordenados de menor a mayor (ej. Gris -> Azul -> Verde -> Naranja -> Rojo).
 */
function crearLutDesdeColores(coloresOrdenados) {
  const c = document.createElement('canvas');
  c.width = 256;
  c.height = 1;
  const ctx = c.getContext('2d');
  const grad = ctx.createLinearGradient(0, 0, 255, 0);

  const lista = Array.isArray(coloresOrdenados) && coloresOrdenados.length > 0
    ? coloresOrdenados
    : ['#94A3B8', '#2563EB', '#16A34A', '#F97316', '#DC2626'];

  if (lista.length === 1) {
    grad.addColorStop(0, lista[0]);
    grad.addColorStop(1, lista[0]);
  } else {
    lista.forEach((hex, idx) => {
      const stop = idx / (lista.length - 1);
      grad.addColorStop(stop, hex);
    });
  }

  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, 256, 1);
  return ctx.getImageData(0, 0, 256, 1).data;
}

/**
 * Superficie Térmica Continua (IDW Normalizado) para Leaflet.
 *
 * Propiedades clave:
 * 1. T(x, y) = sum(w * imp * V) / sum(w * imp)
 *    - Un punto aislado (o al hacer zoom total) tiene EXACTAMENTE su único color de rango
 *      en toda su área (sin anillos arcoíris falsos alrededor de un mismo cliente).
 *    - Puntos cercanos del mismo rango se fusionan en una sola superficie continua del mismo color
 *      (nunca se suman para convertir puntos azules en rojos).
 *    - Entre zonas de distintos rangos el color se interpola suavemente como un mapa de calor real.
 * 2. La opacidad (alpha) depende únicamente de la cobertura espacial, nunca altera el color del rango.
 */
export const ThermalSurfaceHeatmapLayer = L.Layer.extend({
  initialize(puntos = [], coloresOrdenados = [], options = {}) {
    // puntos: [{ lat, lng, level (0..1), importance (>0) }]
    this._puntos = puntos;
    this._colores = coloresOrdenados;
    L.setOptions(this, {
      step: 4,            // Resolución de rejilla interna (px) escalada suavemente por GPU
      maxOpacity: 0.80,   // Opacidad máxima de la superficie térmica
      zeroOpacity: 0.56,  // Opacidad más sutil para zonas puramente en 0 (Gris)
      ...options,
    });
    this._lut = crearLutDesdeColores(coloresOrdenados);
    this._kernelCache = {};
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

    this._gridCanvas = document.createElement('canvas');
    this._gridCtx = this._gridCanvas.getContext('2d');
  },

  /**
   * Precalcula los pesos espaciales IDW y de cobertura para un radio en celdas de rejilla.
   */
  _getKernel(gr) {
    if (this._kernelCache[gr]) return this._kernelCache[gr];

    const size = gr * 2 + 1;
    const idw = new Float32Array(size * size);
    const cov = new Float32Array(size * size);

    for (let dy = -gr; dy <= gr; dy++) {
      for (let dx = -gr; dx <= gr; dx++) {
        const distNorm = Math.sqrt(dx * dx + dy * dy) / gr;
        const idx = (dy + gr) * size + (dx + gr);
        if (distNorm < 1.0) {
          // Peso IDW suave con pico definido en el centro y caída exacta a 0 en el borde (distNorm = 1)
          const falloff = 1.0 - distNorm;
          const smooth = falloff * falloff;
          idw[idx] = smooth / (distNorm * distNorm + 0.04);
          // Cobertura Gaussiana para formar una manta continua sin bordes duros
          cov[idx] = Math.exp(-3.2 * distNorm * distNorm) * falloff;
        }
      }
    }

    const kernel = { gr, size, idw, cov };
    this._kernelCache[gr] = kernel;
    return kernel;
  },

  _reset() {
    if (!this._map || !this._canvas) return;
    const topLeft = this._map.containerPointToLayerPoint([0, 0]);
    L.DomUtil.setPosition(this._canvas, topLeft);

    const size = this._map.getSize();
    if (this._canvas.width !== size.x || this._canvas.height !== size.y) {
      this._canvas.width = size.x;
      this._canvas.height = size.y;
    }
    this._redraw();
  },

  _redraw() {
    if (!this._map || !this._ctx || !this._gridCtx) return;

    const w = this._canvas.width;
    const h = this._canvas.height;
    this._ctx.clearRect(0, 0, w, h);

    if (w === 0 || h === 0 || !this._puntos.length) return;

    const step = this.options.step || 4;
    const gw = Math.max(1, Math.ceil(w / step));
    const gh = Math.max(1, Math.ceil(h / step));

    if (this._gridCanvas.width !== gw || this._gridCanvas.height !== gh) {
      this._gridCanvas.width = gw;
      this._gridCanvas.height = gh;
    }

    const zoom = this._map.getZoom();
    // Radio amplio en zoom de ciudad para formar una superficie continua; más compacto al acercar a nivel calle
    const radiusPx = zoom <= 11 ? 56 : zoom <= 12 ? 50 : zoom <= 13 ? 44 : zoom <= 14 ? 38 : zoom <= 15 ? 32 : zoom <= 16 ? 26 : 20;
    const gr = Math.max(4, Math.round(radiusPx / step));
    const kernel = this._getKernel(gr);
    const kSize = kernel.size;
    const kIdw = kernel.idw;
    const kCov = kernel.cov;

    const totalCells = gw * gh;
    const sumVal = new Float32Array(totalCells);
    const sumWeight = new Float32Array(totalCells);
    const sumCov = new Float32Array(totalCells);

    // Proyectar puntos visibles y acumular en la rejilla IDW
    const padPx = radiusPx + step * 2;
    let visibles = 0;

    for (let i = 0; i < this._puntos.length; i++) {
      const p = this._puntos[i];
      const pt = this._map.latLngToContainerPoint([p.lat, p.lng]);
      if (pt.x < -padPx || pt.y < -padPx || pt.x > w + padPx || pt.y > h + padPx) continue;

      const cx = Math.round(pt.x / step);
      const cy = Math.round(pt.y / step);
      const level = p.level;
      const imp = p.importance || 1.0;

      const xMin = Math.max(0, cx - gr);
      const xMax = Math.min(gw - 1, cx + gr);
      const yMin = Math.max(0, cy - gr);
      const yMax = Math.min(gh - 1, cy + gr);

      for (let gy = yMin; gy <= yMax; gy++) {
        const kyOffset = (gy - cy + gr) * kSize;
        const rowOffset = gy * gw;
        for (let gx = xMin; gx <= xMax; gx++) {
          const kIdx = kyOffset + (gx - cx + gr);
          const wIdw = kIdw[kIdx];
          if (wIdw <= 0) continue;

          const cIdx = rowOffset + gx;
          const weighted = wIdw * imp;
          sumVal[cIdx] += weighted * level;
          sumWeight[cIdx] += weighted;
          sumCov[cIdx] += kCov[kIdx];
        }
      }
      visibles++;
    }

    if (visibles === 0) return;

    const img = this._gridCtx.createImageData(gw, gh);
    const data = img.data;
    const lut = this._lut;
    const maxOp = this.options.maxOpacity ?? 0.80;
    const zeroOp = this.options.zeroOpacity ?? 0.56;
    const tieneBaseCero = Boolean(this.options.tieneBaseCero);

    for (let i = 0; i < totalCells; i++) {
      const sw = sumWeight[i];
      const cov = sumCov[i];
      if (sw <= 0.0001 || cov <= 0.04) continue;

      // Temperatura normalizada en [0, 1]: SIEMPRE es el promedio ponderado real (un solo punto = su color exacto)
      const tNorm = Math.max(0, Math.min(1, sumVal[i] / sw));
      const lutIdx = Math.round(tNorm * 255) * 4;

      // Curva suave de opacidad tipo superficie térmica (sólida dentro de la zona, difusa solo en el contorno externo)
      const covSmooth = Math.min(1, Math.pow(Math.min(1, cov * 1.15), 0.75));
      const targetOp = (tieneBaseCero && tNorm < 0.08)
        ? zeroOp + (tNorm / 0.08) * (maxOp - zeroOp)
        : maxOp;

      const pIdx = i * 4;
      data[pIdx] = lut[lutIdx];
      data[pIdx + 1] = lut[lutIdx + 1];
      data[pIdx + 2] = lut[lutIdx + 2];
      data[pIdx + 3] = Math.round(covSmooth * targetOp * 255);
    }

    this._gridCtx.putImageData(img, 0, 0);

    // Escalar la rejilla a pantalla completa con suavizado bilineal para una superficie continua y sedosa
    this._ctx.imageSmoothingEnabled = true;
    this._ctx.imageSmoothingQuality = 'high';
    this._ctx.drawImage(this._gridCanvas, 0, 0, gw, gh, 0, 0, w, h);
  },

  _animateZoom(e) {
    const scale = this._map.getZoomScale(e.zoom);
    const offset = this._map._getCenterOffset(e.center)._multiplyBy(-scale).subtract(this._map._getMapPanePos());
    L.DomUtil.setTransform(this._canvas, offset, scale);
  },
});

export function createThermalSurfaceHeatmap(puntos, coloresOrdenados, options) {
  return new ThermalSurfaceHeatmapLayer(puntos, coloresOrdenados, options);
}
