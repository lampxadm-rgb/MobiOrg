<div class="row">
    <div class="col-md-4">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0"><?= trans('vehicles.details_title') ?></h5>
            </div>
            <div class="card-body text-center">
                <?php if (!empty($vehicle->photo)): ?>
                    <img src="<?= htmlspecialchars($vehicle->photo) ?>" alt="<?= htmlspecialchars($vehicle->vehicle_name) ?>" class="img-fluid rounded mb-3">
                <?php else: ?>
                    <div class="bg-secondary text-white d-flex justify-content-center align-items-center rounded mb-3" style="height: 200px; font-size: 1.2rem;">
                        <?= trans('vehicles.no_photo') ?>
                    </div>
                <?php endif; ?>
                <h4><?= htmlspecialchars($vehicle->vehicle_name) ?></h4>
                <p class="text-muted mb-1">
                    <?php if ($vehicle->pledge): ?>
                        <span class="badge bg-success"><?= trans('vehicles.pledge') ?></span>
                    <?php else: ?>
                        <span class="badge bg-secondary"><?= trans('vehicles.in_game') ?></span>
                    <?php endif; ?>
                </p>
                <!-- Altri dettagli verranno inseriti qui in futuro -->
            </div>
        </div>
    </div>
    
    <div class="col-md-8">
        <div class="card shadow-sm mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0"><?= trans('vehicles.3d_model') ?></h5>
                <?php if ($modelPath): ?>
                <div class="d-flex flex-wrap gap-2">
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-info active" id="btn-style-solid" title="<?= trans('vehicles.style_solid') ?>"><?= trans('vehicles.style_solid') ?></button>
                        <button type="button" class="btn btn-outline-info" id="btn-style-wireframe" title="<?= trans('vehicles.style_wireframe') ?>"><?= trans('vehicles.style_wireframe') ?></button>
                        <button type="button" class="btn btn-outline-info" id="btn-style-hologram" title="<?= trans('vehicles.style_hologram') ?>"><?= trans('vehicles.style_hologram') ?></button>
                        <button type="button" class="btn btn-outline-info" id="btn-style-xray" title="<?= trans('vehicles.style_xray') ?>"><?= trans('vehicles.style_xray') ?></button>
                    </div>
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-primary active" id="btn-rotate" title="<?= trans('vehicles.rotation') ?>">
                            <i class="bi bi-arrow-repeat"></i> <?= trans('vehicles.rotation') ?>
                        </button>
                        <button type="button" class="btn btn-outline-primary" id="btn-reset" title="<?= trans('vehicles.reset') ?>">
                            <i class="bi bi-aspect-ratio"></i> <?= trans('vehicles.reset') ?>
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-body p-0" style="height: 600px; background-color: #1a1a1a; position: relative;" id="container-3d">
                <?php if ($modelPath): ?>
                    <div id="loading-spinner" class="d-flex justify-content-center align-items-center w-100 h-100 position-absolute" style="background: rgba(0,0,0,0.7); top:0; left:0; z-index:10; color:white;">
                        <div class="text-center">
                            <div class="spinner-grow text-primary mb-2" role="status"></div>
                            <div><?= trans('vehicles.loading_model') ?></div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="d-flex justify-content-center align-items-center w-100 h-100 flex-column text-muted">
                        <i class="bi bi-box" style="font-size: 4rem;"></i>
                        <p class="mt-3"><?= trans('vehicles.no_3d_model') ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($modelPath): ?>
<!-- Three.js Setup tramite Import Map -->
<script type="importmap">
{
  "imports": {
    "three": "https://unpkg.com/three@0.160.0/build/three.module.js",
    "three/addons/": "https://unpkg.com/three@0.160.0/examples/jsm/"
  }
}
</script>
<script type="module">
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

document.addEventListener("DOMContentLoaded", function() {
    const container = document.getElementById('container-3d');
    if (!container) return;

    const spinner = document.getElementById('loading-spinner');
    
    let scene, camera, renderer, model, controls;
    let isRotating = true;
    let reqAnimFrame;
    const originalMaterials = new Map();

    function init() {
        // 1. Scena
        scene = new THREE.Scene();

        // 2. Camera
        camera = new THREE.PerspectiveCamera(45, container.clientWidth / container.clientHeight, 0.1, 2000);
        camera.position.set(0, 10, 30);
        
        // 3. Renderer
        renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
        renderer.setSize(container.clientWidth, container.clientHeight);
        renderer.setPixelRatio(window.devicePixelRatio);
        container.appendChild(renderer.domElement);

        // 4. Luci
        const ambientLight = new THREE.AmbientLight(0xffffff, 0.7);
        scene.add(ambientLight);
        
        const dirLight = new THREE.DirectionalLight(0xffffff, 1);
        dirLight.position.set(10, 20, 10);
        scene.add(dirLight);
        
        const dirLight2 = new THREE.DirectionalLight(0x7799ff, 0.5);
        dirLight2.position.set(-10, -10, -10);
        scene.add(dirLight2);

        // 5. Caricatore Modello
        const loader = new GLTFLoader();
        loader.load('<?= htmlspecialchars($modelPath) ?>', function(gltf) {
            model = gltf.scene;
            
            // Centra il modello e scala per renderlo visibile
            const box = new THREE.Box3().setFromObject(model);
            const center = box.getCenter(new THREE.Vector3());
            const size = box.getSize(new THREE.Vector3());
            const maxDim = Math.max(size.x, size.y, size.z);
            
            // Scala standard attorno ai 20 units
            const scale = 20 / maxDim;
            model.scale.setScalar(scale);
            model.position.sub(center.multiplyScalar(scale));
            
            // Salva materiali originali (solidi base) per i reset
            model.traverse((node) => {
                if (node.isMesh) {
                    // Backup del mateiale originale
                    if (node.material) {
                        originalMaterials.set(node.uuid, node.material.clone());
                    } else {
                        const defaultMat = new THREE.MeshStandardMaterial({ color: 0x999999, metalness: 0.5, roughness: 0.5 });
                        originalMaterials.set(node.uuid, defaultMat);
                        node.material = defaultMat;
                    }
                }
            });

            scene.add(model);
            
            if (spinner) spinner.classList.replace('d-flex', 'd-none');

            animate();
        }, undefined, function(error) {
            console.error(error);
            if (spinner) { spinner.innerHTML = '<div class="text-danger text-center"><i class="bi bi-exclamation-triangle fs-1"></i><br>' + '<?= trans('vehicles.model_load_error') ?>' + '</div>'; }
        });

        // 6. Controlli Orbit
        controls = new OrbitControls(camera, renderer.domElement);
        controls.enableDamping = true;
        controls.dampingFactor = 0.05;
        // Gestiamo noi la rotazione
        controls.autoRotate = isRotating;
        controls.autoRotateSpeed = 1.0;

        window.addEventListener('resize', onWindowResize);
        setupButtons();
    }

    function createWireframeMaterial() {
        return new THREE.MeshBasicMaterial({
            color: 0x00f2ff,
            wireframe: true,
            transparent: true,
            opacity: 0.7,
            side: THREE.DoubleSide
        });
    }

    function createHologramMaterial() {
        return new THREE.MeshBasicMaterial({
            color: 0x00aaff,
            wireframe: true,
            transparent: true,
            opacity: 0.2,
            side: THREE.DoubleSide,
            blending: THREE.AdditiveBlending
        });
    }

    function createXRayMaterial() {
        return new THREE.MeshStandardMaterial({
            color: 0xffffff,
            transparent: true,
            opacity: 0.15,
            side: THREE.DoubleSide,
            emissive: new THREE.Color(0x00f2ff),
            emissiveIntensity: 0.5,
            wireframe: false
        });
    }

    function setStyle(type) {
        if (!model) return;

        const wireMat = createWireframeMaterial();
        const holoMat = createHologramMaterial();
        const xrayMat = createXRayMaterial();

        model.traverse((node) => {
            if (node.isMesh) {
                if (type === 'wireframe') {
                    node.material = wireMat;
                } else if (type === 'hologram') {
                    node.material = holoMat;
                } else if (type === 'xray') {
                    node.material = xrayMat;
                } else { // solido base
                    node.material = originalMaterials.get(node.uuid);
                }
            }
        });
    }

    function setupButtons() {
        const btnSolid = document.getElementById('btn-style-solid');
        const btnWire = document.getElementById('btn-style-wireframe');
        const btnHolo = document.getElementById('btn-style-hologram');
        const btnXray = document.getElementById('btn-style-xray');
        const btnRotate = document.getElementById('btn-rotate');
        const btnReset = document.getElementById('btn-reset');
        
        const styleBtns = [btnSolid, btnWire, btnHolo, btnXray];
        
        btnSolid.addEventListener('click', () => {
            styleBtns.forEach(b => b.classList.remove('active'));
            btnSolid.classList.add('active');
            setStyle('solid');
        });
        
        btnWire.addEventListener('click', () => {
            styleBtns.forEach(b => b.classList.remove('active'));
            btnWire.classList.add('active');
            setStyle('wireframe');
        });
        
        btnHolo.addEventListener('click', () => {
            styleBtns.forEach(b => b.classList.remove('active'));
            btnHolo.classList.add('active');
            setStyle('hologram');
        });

        btnXray.addEventListener('click', () => {
            styleBtns.forEach(b => b.classList.remove('active'));
            btnXray.classList.add('active');
            setStyle('xray');
        });
        
        btnRotate.addEventListener('click', () => {
            isRotating = !isRotating;
            controls.autoRotate = isRotating;
            if (isRotating) {
                btnRotate.classList.add('active');
            } else {
                btnRotate.classList.remove('active');
            }
        });
        
        btnReset.addEventListener('click', () => {
            camera.position.set(0, 10, 30);
            controls.target.set(0, 0, 0);
            controls.update();
        });
    }

    function onWindowResize() {
        if (!camera || !renderer || !container) return;
        camera.aspect = container.clientWidth / container.clientHeight;
        camera.updateProjectionMatrix();
        renderer.setSize(container.clientWidth, container.clientHeight);
    }

    function animate() {
        reqAnimFrame = requestAnimationFrame(animate);
        controls.update(); // necessario per il damping e autoRotate
        renderer.render(scene, camera);
    }

    init();
});
</script>
<?php endif; ?>
