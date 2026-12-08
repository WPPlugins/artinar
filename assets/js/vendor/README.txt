Third-party code bundled with ArtInAR
=====================================

Loaded only on product pages, and only when Settings > Art In AR > Living
product image is switched on with the "3D model" display. Shipped with the
plugin instead of loaded from a CDN, so a shop makes no requests to third
parties for it.

model-viewer/model-viewer.min.js
  @google/model-viewer 4.4.0, unmodified (dist/model-viewer.min.js)
  https://github.com/google/model-viewer - https://www.npmjs.com/package/@google/model-viewer
  License: Apache-2.0 (model-viewer/LICENSE). Includes three.js (MIT),
  lit (BSD-3-Clause), fflate (MIT) and gainmap-js (MIT).

basis/basis_transcoder.js, basis/basis_transcoder.wasm
  Basis Universal transcoder as shipped with three.js 0.183.2, unmodified
  (examples/jsm/libs/basis/), the three.js release model-viewer 4.4.0 is built on.
  https://github.com/BinomialLLC/basis_universal
  License: Apache-2.0 (basis/LICENSE).
  Needed because ArtInAR models use KTX2 (Basis) textures; without a local copy
  model-viewer would fetch the transcoder from www.gstatic.com.
