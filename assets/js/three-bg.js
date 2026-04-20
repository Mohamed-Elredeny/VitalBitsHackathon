// Animated 3D background — wireframe icosahedron + drifting particles (AIU maroon + gold).
import * as THREE from 'https://unpkg.com/three@0.160.0/build/three.module.js';

const canvas = document.getElementById('three-bg');
const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true });
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));

const scene  = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(60, 1, 0.1, 100);
camera.position.z = 6;

// Central wireframe — maroon
const geo  = new THREE.IcosahedronGeometry(2.2, 1);
const mat  = new THREE.MeshBasicMaterial({ color: 0x0a1f5c, wireframe: true, transparent: true, opacity: 0.55 });
const mesh = new THREE.Mesh(geo, mat);
scene.add(mesh);

// Gold halo ring
const ringGeo = new THREE.TorusGeometry(3.1, 0.015, 16, 120);
const ringMat = new THREE.MeshBasicMaterial({ color: 0xe2231a, transparent: true, opacity: 0.55 });
const ring = new THREE.Mesh(ringGeo, ringMat);
scene.add(ring);

// Drifting particles — gold
const pCount = 420;
const pPos = new Float32Array(pCount * 3);
for (let i = 0; i < pCount; i++) {
  pPos[i*3+0] = (Math.random() - 0.5) * 18;
  pPos[i*3+1] = (Math.random() - 0.5) * 12;
  pPos[i*3+2] = (Math.random() - 0.5) * 14;
}
const pGeo = new THREE.BufferGeometry();
pGeo.setAttribute('position', new THREE.BufferAttribute(pPos, 3));
const pMat = new THREE.PointsMaterial({ color: 0xe2231a, size: 0.035, transparent: true, opacity: 0.7 });
const points = new THREE.Points(pGeo, pMat);
scene.add(points);

function resize() {
  const w = window.innerWidth, h = window.innerHeight;
  renderer.setSize(w, h, false);
  camera.aspect = w / h;
  camera.updateProjectionMatrix();
}
resize();
window.addEventListener('resize', resize);

let t = 0;
function tick() {
  t += 0.005;
  mesh.rotation.x = t * 0.6;
  mesh.rotation.y = t * 0.8;
  ring.rotation.x = t * 0.4;
  ring.rotation.y = -t * 0.3;
  points.rotation.y = t * 0.12;
  renderer.render(scene, camera);
  requestAnimationFrame(tick);
}
tick();
