import * as THREE from 'three';
import { OrbitControls as OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { LDrawLoader as LDrawLoader } from 'three/addons/loaders/LDrawLoader.js';
import { HDRLoader as RGBELoader } from 'three/addons/loaders/HDRLoader.js';
import { LDrawConditionalLineMaterial } from 'three/addons/materials/LDrawConditionalLineMaterial.js';

(function () {
    let default_player_config = {
        debug: false,
        design: {
            trans: true,
        },
        webgl: {
            lighting: {
                lights: {
                    directional: true,
                    directional2: true,
                    ambient: true,
                },
                hdri: {
                    enabled: true,
                    background: false,
                    path: 'https://cdn.jsdelivr.net/gh/susstevedev/gr8brik/hdris/autumn_field_puresky_1k.hdr',
                },
            },
        },
        model: {
            allow_legacy_model: true,
            path: 'https://susstevedev.github.io/gr8brik-ldraw-fork/ldraw-parts/',
            lines: {
                ldraw: true,
            },
        }
    };

    window.playerconfig ??= {};

    for (var [k, v] of Object.entries(default_player_config)) {
        if (!(k in window.playerconfig)) {
            window.playerconfig[k] = v;
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        document.getElementById('retry').onclick = function () {
            window.location.reload();
        }

        let debug = window.playerconfig.debug;

        if (debug) {
            console.log(JSON.stringify(window.playerconfig));
        }

        const image = document.getElementById("image");
        const viewer = document.getElementById("viewer");
        const loading = document.getElementById("loading");
        const wmark = document.getElementById("watermark");

        const model_file = new URLSearchParams(window.location.search).get("model");

        const stat_date = document.getElementById("date-v2");
        const stat_username = document.getElementById("username");
        const stat_name = document.getElementById("stats");
        const button_settings = document.getElementById("web-settings");

        loading.innerHTML = "Loading creation...";

        if (!model_file) {
            console.error("invalid creation file");
            loading.innerHTML = "Creation not found";
            return;
        }

        async function load(model_file) {
            try {
                await fetch(`/ajax/v2/creations?getCreation=true&id=${model_file}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`Server returned the error ${response.statusText}`);
                    }
                    return response.text();
                })
                .then(text => {
                    try {
                        window.creation_data = text;
                        return JSON.parse(text);
                    } catch (error) {
                        throw new Error(response);
                    }
                })
                .then(json => {
                    image.src = json.screenshot;

                    if (json.legacy == 1) {
                        window.location = `/legacy_viewer.html?model=${model_file}`;
                    }
                    if(json.is_removed == 1) {
                        throw new Error('Not allowed');
                    }
                })

                loading.innerText = "Loading perms...";
                await fetch(`/ajax/creationFile?auth=true&creId=${model_file}`, {
                    "credentials": "include",
                    "method": "GET",
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`Server returned the error ${response.statusText}`);
                    }
                    return response.json();
                })
                .then(viewer_sess => {
                    try {
                        window.viewer_sess = viewer_sess.auth;
                        return viewer_sess.auth;
                    } catch (error) {
                        throw new Error(response);
                    }
                })
                loading.innerText = "Loading creation file...";
                await fetch(`/ajax/creationFile`, {
                    "credentials": "include",
                    "method": "POST",
                    "body": new URLSearchParams({queryFile: true, id: model_file, auth: viewer_sess}),
                })
                .then(response => {
                    if (!response.ok) {
                        return response.json().then((json) => {
                            return Promise.reject(json);
                        });
                    }
                    return response.json();
                })
                .then(text => {
                    try {
                        load_model_data(text);
                    } catch (error) {
                        throw new Error(error);
                    }
                })
            } catch (error) {
                loading.innerHTML = error.message;
                document.getElementById("retry").style.display = "block";
            }
        }

        load(model_file);

        function load_model_data(model_data) {
            loading.innerText = "Creating the scene...";

            var scene = new THREE.Scene();

            var renderer = new THREE.WebGLRenderer({ canvas: viewer, antialias: true, alpha: true });
            renderer.setSize(window.innerWidth, window.innerHeight);
            renderer.setClearAlpha(0);

            var camera = new THREE.PerspectiveCamera(45, window.innerWidth / window.innerHeight, 0.1, 10000);

            if (model_data.camera) {
                camera.position.set(model_data.camera.x, model_data.camera.y, model_data.camera.z);
            } else {
                camera.position.set(250, 250, 250);
            }

            if(window.playerconfig.webgl.lighting.lights.ambient === true) {
                var ambient = new THREE.AmbientLight(0xffffff);
                scene.add(ambient);
            }

            if(window.playerconfig.webgl.lighting.lights.directional === true) {
                var directional = new THREE.DirectionalLight(0xffffff, 2.5);
                directional.position.set(camera.position.x, camera.position.y, camera.position.z);
                scene.add(directional);
            }

            if(window.playerconfig.webgl.lighting.lights.directional2 === true) {
                var directional2 = new THREE.DirectionalLight(0xffffff, 2.5);
                directional2.position.set(camera.position.x - camera.position.x * 2, camera.position.y - camera.position.y * 2, camera.position.z - camera.position.z * 2);
                scene.add(directional2);
            }

            if (debug === true) {
                console.log(camera.position.x - camera.position.x * 2, camera.position.y - camera.position.y * 2, camera.position.z - camera.position.z * 2);
                console.log(camera.position.x, camera.position.y, camera.position.z);
            }

            var controls = new OrbitControls(camera, renderer.domElement);

            var loader = new LDrawLoader();
            var ldr_path = window.playerconfig.model.path;

            loader.preloadMaterials(ldr_path + 'colors/ldconfig.ldr');
            loader.setConditionalLineMaterial(LDrawConditionalLineMaterial);
            loader.setPartsLibraryPath(ldr_path + 'actual/');
            loader.setPath(ldr_path + 'actual/parts/');

            var rgbe_loader = new RGBELoader();

            if (window.playerconfig.webgl.lighting.hdri.enabled === true) {
                rgbe_loader.load(window.playerconfig.webgl.lighting.hdri.path, function (texture) {
                    texture.mapping = THREE.EquirectangularReflectionMapping;
                    scene.environment = texture;
                    scene.environmentIntensity = 0.25;

                    if(window.playerconfig.webgl.lighting.hdri.background === true) {
                        scene.background = texture;
                    }
                });
            }

            window.ldrawColors = [{ "code": 0, "name": "Black", "hex": "#1B2A34", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 1, "name": "Blue", "hex": "#1E5AA8", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 2, "name": "Green", "hex": "#00852B", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 3, "name": "Dark Turquoise", "hex": "#069D9F", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 4, "name": "Red", "hex": "#B40000", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 5, "name": "Dark Pink", "hex": "#D3359D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 6, "name": "Brown", "hex": "#543324", "edge": "#1E1E1E", "alpha": 255, "type": "solid" }, { "code": 7, "name": "Light Grey", "hex": "#8A928D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 8, "name": "Dark Grey", "hex": "#545955", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 9, "name": "Light Blue", "hex": "#97CBD9", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 10, "name": "Bright Green", "hex": "#58AB41", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 11, "name": "Light Turquoise", "hex": "#00AAA4", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 12, "name": "Salmon", "hex": "#F06D61", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 13, "name": "Pink", "hex": "#F6A9BB", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 14, "name": "Yellow", "hex": "#FAC80A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 15, "name": "White", "hex": "#F4F4F4", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 17, "name": "Light Green", "hex": "#ADD9A8", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 18, "name": "Light Yellow", "hex": "#FFD67F", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 19, "name": "Tan", "hex": "#D7BA8C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20, "name": "Light Violet", "hex": "#AFBED6", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 22, "name": "Purple", "hex": "#671F81", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 23, "name": "Dark Blue Violet", "hex": "#0E3E9A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 25, "name": "Orange", "hex": "#D67923", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 26, "name": "Magenta", "hex": "#901F76", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 27, "name": "Lime", "hex": "#A5CA18", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 28, "name": "Dark Tan", "hex": "#897D62", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 29, "name": "Bright Pink", "hex": "#FF9ECD", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30, "name": "Medium Lavender", "hex": "#A06EB9", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 31, "name": "Lavender", "hex": "#CDA4DE", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 68, "name": "Very Light Orange", "hex": "#FDC383", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 69, "name": "Bright Reddish Lilac", "hex": "#8A12A8", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 70, "name": "Reddish Brown", "hex": "#5F3109", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 71, "name": "Light Bluish Grey", "hex": "#969696", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 72, "name": "Dark Bluish Grey", "hex": "#646464", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 73, "name": "Medium Blue", "hex": "#7396C8", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 74, "name": "Medium Green", "hex": "#7FC475", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 77, "name": "Light Pink", "hex": "#FECCCF", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 78, "name": "Light Nougat", "hex": "#FFC995", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 84, "name": "Medium Nougat", "hex": "#AA7D55", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 85, "name": "Medium Lilac", "hex": "#441A91", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 86, "name": "Light Brown", "hex": "#7B5D41", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 89, "name": "Blue Violet", "hex": "#1C58A7", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 92, "name": "Nougat", "hex": "#BB805A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 100, "name": "Light Salmon", "hex": "#F9B7A5", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 110, "name": "Violet", "hex": "#26469A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 112, "name": "Medium Violet", "hex": "#4861AC", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 115, "name": "Medium Lime", "hex": "#B7D425", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 118, "name": "Aqua", "hex": "#9CD6CC", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 120, "name": "Light Lime", "hex": "#DEEA92", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 121, "name": "Light Orange", "hex": "#F89A39", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 123, "name": "Dark Salmon", "hex": "#EE5434", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 125, "name": "Spud Orange", "hex": "#F9A777", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 128, "name": "Dark Nougat", "hex": "#AD6140", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 151, "name": "Very Light Bluish Grey", "hex": "#C8C8C8", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 180, "name": "Dark Yellow", "hex": "#DD982E", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 191, "name": "Bright Light Orange", "hex": "#FCAC00", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 212, "name": "Bright Light Blue", "hex": "#9DC3F7", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 213, "name": "Medium Blue Violet", "hex": "#476FB6", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 216, "name": "Rust", "hex": "#872B17", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 218, "name": "Reddish Lilac", "hex": "#8E5597", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 219, "name": "Lilac", "hex": "#564E9D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 220, "name": "Light Lilac", "hex": "#9195CA", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 225, "name": "Warm Yellowish Orange", "hex": "#FAA964", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 226, "name": "Bright Light Yellow", "hex": "#FFEC6C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 232, "name": "Sky Blue", "hex": "#77C9D8", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 272, "name": "Dark Blue", "hex": "#19325A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 288, "name": "Dark Green", "hex": "#00451A", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 295, "name": "Flamingo Pink", "hex": "#FF94C2", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 308, "name": "Dark Brown", "hex": "#352100", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 313, "name": "Maersk Blue", "hex": "#ABD9FF", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 320, "name": "Dark Red", "hex": "#720012", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 321, "name": "Dark Azure", "hex": "#469BC3", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 322, "name": "Medium Azure", "hex": "#68C3E2", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 323, "name": "Light Aqua", "hex": "#D3F2EA", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 326, "name": "Yellowish Green", "hex": "#E2F99A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 330, "name": "Olive Green", "hex": "#77774E", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 335, "name": "Sand Red", "hex": "#88605E", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 351, "name": "Medium Dark Pink", "hex": "#F785B1", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 353, "name": "Coral", "hex": "#FF6D77", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 366, "name": "Earth Orange", "hex": "#D86D2C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 368, "name": "Neon Yellow", "hex": "#EDFF21", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 370, "name": "Medium Brown", "hex": "#755945", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 371, "name": "Medium Tan", "hex": "#CCA373", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 373, "name": "Sand Purple", "hex": "#75657D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 378, "name": "Sand Green", "hex": "#708E7C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 379, "name": "Sand Blue", "hex": "#70819A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 402, "name": "Reddish Orange", "hex": "#CA4C0B", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 422, "name": "Sienna Brown", "hex": "#915C3C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 423, "name": "Umber Brown", "hex": "#543F33", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 424, "name": "Ochre Yellow", "hex": "#DD9E47", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 430, "name": "Warm Pink", "hex": "#F79B9B", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 431, "name": "Bright Blue Violet", "hex": "#665EA7", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 450, "name": "Fabuland Brown", "hex": "#D27744", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 462, "name": "Medium Orange", "hex": "#F58624", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 484, "name": "Dark Orange", "hex": "#91501C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 503, "name": "Very Light Grey", "hex": "#BCB4A5", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 508, "name": "Fabuland Red", "hex": "#C65127", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 509, "name": "Fabuland Orange", "hex": "#CF8A47", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 510, "name": "Fabuland Lime", "hex": "#ACE35A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 10015, "name": "Lemon", "hex": "#FFF230", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 10017, "name": "Rose Pink", "hex": "#FF9494", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 10022, "name": "Yellowish Dark Pink", "hex": "#D05098", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 32, "name": "Trans Black IR Lens", "hex": "#000000", "edge": "#333333", "alpha": 210, "type": "transparent" }, { "code": 33, "name": "Trans Dark Blue", "hex": "#0020A0", "edge": "#000B38", "alpha": 128, "type": "transparent" }, { "code": 34, "name": "Trans Green", "hex": "#237841", "edge": "#174F2B", "alpha": 128, "type": "transparent" }, { "code": 35, "name": "Trans Bright Green", "hex": "#56E646", "edge": "#27AF18", "alpha": 128, "type": "transparent" }, { "code": 36, "name": "Trans Red", "hex": "#C91A09", "edge": "#660D05", "alpha": 128, "type": "transparent" }, { "code": 37, "name": "Trans Dark Pink", "hex": "#DF6695", "edge": "#B9275F", "alpha": 128, "type": "transparent" }, { "code": 38, "name": "Trans Neon Orange", "hex": "#FF800D", "edge": "#A85100", "alpha": 128, "type": "transparent" }, { "code": 39, "name": "Trans Very Light Blue", "hex": "#C1DFF0", "edge": "#6FB4DC", "alpha": 128, "type": "transparent" }, { "code": 40, "name": "Trans Brown", "hex": "#635F52", "edge": "#2A2823", "alpha": 128, "type": "transparent" }, { "code": 41, "name": "Trans Medium Blue", "hex": "#559AB7", "edge": "#326276", "alpha": 128, "type": "transparent" }, { "code": 42, "name": "Trans Neon Green", "hex": "#C0FF00", "edge": "#739900", "alpha": 128, "type": "transparent" }, { "code": 43, "name": "Trans Light Blue", "hex": "#AEE9EF", "edge": "#59D1DE", "alpha": 128, "type": "transparent" }, { "code": 44, "name": "Trans Bright Reddish Lilac", "hex": "#96709F", "edge": "#5F4365", "alpha": 128, "type": "transparent" }, { "code": 45, "name": "Trans Pink", "hex": "#FC97AC", "edge": "#F9345B", "alpha": 128, "type": "transparent" }, { "code": 46, "name": "Trans Yellow", "hex": "#F5CD2F", "edge": "#B49208", "alpha": 128, "type": "transparent" }, { "code": 47, "name": "Trans Clear", "hex": "#FCFCFC", "edge": "#C9C9C9", "alpha": 128, "type": "transparent" }, { "code": 52, "name": "Trans Purple", "hex": "#A5A5CB", "edge": "#6464A6", "alpha": 128, "type": "transparent" }, { "code": 54, "name": "Trans Neon Yellow", "hex": "#DAB000", "edge": "#755E00", "alpha": 128, "type": "transparent" }, { "code": 57, "name": "Trans Orange", "hex": "#F08F1C", "edge": "#9E5C0A", "alpha": 128, "type": "transparent" }, { "code": 158, "name": "Trans Neon Red", "hex": "#F18EBB", "edge": "#E63384", "alpha": 128, "type": "transparent" }, { "code": 227, "name": "Trans Bright Light Green", "hex": "#B5D96C", "edge": "#86B22E", "alpha": 128, "type": "transparent" }, { "code": 231, "name": "Trans Bright Light Orange", "hex": "#FCB76D", "edge": "#FA860A", "alpha": 128, "type": "transparent" }, { "code": 234, "name": "Trans Fire Yellow", "hex": "#FBE890", "edge": "#F7D22B", "alpha": 128, "type": "transparent" }, { "code": 284, "name": "Trans Reddish Lilac", "hex": "#C281A5", "edge": "#944771", "alpha": 128, "type": "transparent" }, { "code": 285, "name": "Trans Light Green", "hex": "#7DC291", "edge": "#46955D", "alpha": 128, "type": "transparent" }, { "code": 293, "name": "Trans Light Blue Violet", "hex": "#6BABE4", "edge": "#247BC6", "alpha": 128, "type": "transparent" }, { "code": 10375, "name": "Trans Black", "hex": "#212121", "edge": "#545454", "alpha": 128, "type": "transparent" }, { "code": 11015, "name": "Trans White", "hex": "#F4F4F4", "edge": "#C1C1C1", "alpha": 174, "type": "transparent" }, { "code": 11019, "name": "Trans Tan", "hex": "#D7BA8C", "edge": "#BC8D41", "alpha": 128, "type": "transparent" }, { "code": 60, "name": "Chrome Antique Brass", "hex": "#645A4C", "edge": "#665B4D", "alpha": 255, "type": "chrome" }, { "code": 61, "name": "Chrome Blue", "hex": "#6C96BF", "edge": "#3D638A", "alpha": 255, "type": "chrome" }, { "code": 62, "name": "Chrome Green", "hex": "#3CB371", "edge": "#226741", "alpha": 255, "type": "chrome" }, { "code": 63, "name": "Chrome Pink", "hex": "#AA4D8E", "edge": "#632C52", "alpha": 255, "type": "chrome" }, { "code": 64, "name": "Chrome Black", "hex": "#1B2A34", "edge": "#3D5F76", "alpha": 255, "type": "chrome" }, { "code": 334, "name": "Chrome Gold", "hex": "#DFC176", "edge": "#C2982E", "alpha": 255, "type": "chrome" }, { "code": 383, "name": "Chrome Silver", "hex": "#CECECE", "edge": "#9C9C9C", "alpha": 255, "type": "chrome" }, { "code": 83, "name": "Pearl Black", "hex": "#0A1327", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 134, "name": "Copper", "hex": "#764D3B", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 135, "name": "Pearl Light Grey", "hex": "#A0A0A0", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 137, "name": "Metallic Blue", "hex": "#5B7590", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 142, "name": "Pearl Light Gold", "hex": "#DEAC66", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 147, "name": "Pearl Dark Gold", "hex": "#83724F", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 148, "name": "Pearl Dark Grey", "hex": "#484D48", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 150, "name": "Pearl Very Light Grey", "hex": "#989B99", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 176, "name": "Pearl Red", "hex": "#945148", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 178, "name": "Pearl Yellow", "hex": "#AB673A", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 179, "name": "Pearl Silver", "hex": "#898788", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 183, "name": "Pearl White", "hex": "#F6F2DF", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 184, "name": "Metallic Bright Red", "hex": "#D60026", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 185, "name": "Metallic Bright Blue", "hex": "#0059A3", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 186, "name": "Metallic Dark Green", "hex": "#008E3C", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 187, "name": "Pearl Brown", "hex": "#57392C", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 189, "name": "Reddish Gold", "hex": "#AC8247", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 200, "name": "Lemon Metallic", "hex": "#708224", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 296, "name": "Cool Silver", "hex": "#ADADAD", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 297, "name": "Pearl Gold", "hex": "#AA7F2E", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 315, "name": "Flat Silver", "hex": "#8C8C8C", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 316, "name": "Titanium Metallic", "hex": "#3E3C39", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 342, "name": "Conductive Black", "hex": "#3E3C39", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 346, "name": "Reddish Copper", "hex": "#803D07", "edge": "#333333", "alpha": 255, "type": "pearlescent" }, { "code": 80, "name": "Metallic Silver", "hex": "#767676", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 81, "name": "Metallic Green", "hex": "#C2C06F", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 82, "name": "Metallic Gold", "hex": "#DBAC34", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 87, "name": "Metallic Dark Grey", "hex": "#3E3C39", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 300, "name": "Metallic Copper", "hex": "#C27F53", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 10045, "name": "Metallic Light Blue", "hex": "#97CBD9", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 10046, "name": "Metallic Pink", "hex": "#AD659A", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 10049, "name": "Metallic Light Pink", "hex": "#FECCCF", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 332, "name": "Fluorescent Red Ink", "hex": "#D06D4F", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 333, "name": "Fluorescent Green Ink", "hex": "#DBEA7A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 21, "name": "Glow In Dark Opaque", "hex": "#E0FFB0", "edge": "#B8FF4D", "alpha": 240, "type": "transparent" }, { "code": 79, "name": "Milky White", "hex": "#EEEEEE", "edge": "#BABABA", "alpha": 240, "type": "transparent" }, { "code": 294, "name": "Glow In Dark Trans", "hex": "#BDC6AD", "edge": "#8D9D72", "alpha": 240, "type": "transparent" }, { "code": 329, "name": "Glow In Dark White", "hex": "#F5F3D7", "edge": "#E0DA85", "alpha": 240, "type": "transparent" }, { "code": 114, "name": "Glitter Trans Dark Pink", "hex": "#DF6695", "edge": "#B9275F", "alpha": 128, "type": "glitter" }, { "code": 117, "name": "Glitter Trans Clear", "hex": "#EEEEEE", "edge": "#BABABA", "alpha": 128, "type": "glitter" }, { "code": 129, "name": "Glitter Trans Purple", "hex": "#640061", "edge": "#000000", "alpha": 128, "type": "glitter" }, { "code": 302, "name": "Glitter Trans Light Blue", "hex": "#AEE9EF", "edge": "#59D1DE", "alpha": 128, "type": "glitter" }, { "code": 339, "name": "Glitter Trans Neon Green", "hex": "#C0FF00", "edge": "#739900", "alpha": 128, "type": "glitter" }, { "code": 341, "name": "Glitter Trans Orange", "hex": "#F08F1C", "edge": "#9E5C0A", "alpha": 128, "type": "glitter" }, { "code": 10351, "name": "Glitter Trans Bright Green", "hex": "#56E646", "edge": "#27AF18", "alpha": 128, "type": "glitter" }, { "code": 360, "name": "Opal Trans Clear", "hex": "#FCFCFC", "edge": "#C9C9C9", "alpha": 240, "type": "glitter" }, { "code": 362, "name": "Opal Trans Light Blue", "hex": "#AEE9EF", "edge": "#59D1DE", "alpha": 200, "type": "glitter" }, { "code": 363, "name": "Opal Trans Black", "hex": "#635F52", "edge": "#2A2823", "alpha": 200, "type": "glitter" }, { "code": 364, "name": "Opal Trans Dark Pink", "hex": "#DF6695", "edge": "#B9275F", "alpha": 200, "type": "glitter" }, { "code": 365, "name": "Opal Trans Purple", "hex": "#671F81", "edge": "#441456", "alpha": 200, "type": "glitter" }, { "code": 367, "name": "Opal Trans Green", "hex": "#237841", "edge": "#174F2B", "alpha": 200, "type": "glitter" }, { "code": 376, "name": "Opal Trans Yellow", "hex": "#F5CD2F", "edge": "#B49208", "alpha": 200, "type": "glitter" }, { "code": 10366, "name": "Opal Trans Dark Blue", "hex": "#0020A0", "edge": "#000B38", "alpha": 200, "type": "glitter" }, { "code": 75, "name": "Speckle Black Copper", "hex": "#000000", "edge": "#AB6038", "alpha": 255, "type": "speckle" }, { "code": 76, "name": "Speckle Dark Bluish Grey Silver", "hex": "#635F61", "edge": "#898788", "alpha": 255, "type": "speckle" }, { "code": 132, "name": "Speckle Black Silver", "hex": "#000000", "edge": "#898788", "alpha": 255, "type": "speckle" }, { "code": 133, "name": "Speckle Black Gold", "hex": "#000000", "edge": "#DBAC34", "alpha": 255, "type": "speckle" }, { "code": 30000, "name": "Modulex Clear", "hex": "#FCFCFC", "edge": "#C9C9C9", "alpha": 128, "type": "transparent" }, { "code": 30001, "name": "Modulex White", "hex": "#F4F4F4", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30002, "name": "Modulex Light Grey", "hex": "#8A928D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30003, "name": "Modulex Black", "hex": "#34434D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30004, "name": "Modulex Terracotta", "hex": "#D27744", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30005, "name": "Modulex Buff", "hex": "#D7BA8C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30006, "name": "Modulex Ochre Yellow", "hex": "#FED557", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30007, "name": "Modulex Olive Green", "hex": "#7C9051", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30008, "name": "Modulex Teal Blue", "hex": "#467083", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30009, "name": "Modulex Brown", "hex": "#907450", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30010, "name": "Modulex Strong Red", "hex": "#B40000", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30011, "name": "Modulex Pastel Blue", "hex": "#ABD9FF", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30012, "name": "Modulex Orange", "hex": "#D86D2C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30013, "name": "Modulex Red", "hex": "#C65127", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30014, "name": "Modulex Pastel Green", "hex": "#78FC78", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30015, "name": "Modulex Lemon", "hex": "#FFF230", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30016, "name": "Modulex Pink", "hex": "#F785B1", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30032, "name": "Modulex Light Bluish Grey", "hex": "#AFB5C7", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30033, "name": "Modulex Pink Red", "hex": "#F45C40", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30034, "name": "Modulex Aqua Green", "hex": "#27867E", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30035, "name": "Modulex Light Yellow", "hex": "#FFE371", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30037, "name": "Modulex Violet", "hex": "#BD7D85", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30038, "name": "Modulex Medium Blue", "hex": "#61AFFF", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30039, "name": "Modulex Light Orange", "hex": "#F7AD63", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30040, "name": "Modulex Charcoal Grey", "hex": "#595D60", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30054, "name": "Modulex Dark Brown", "hex": "#330000", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 30080, "name": "Modulex Foil White", "hex": "#F4F4F4", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30081, "name": "Modulex Foil Black", "hex": "#34434D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30082, "name": "Modulex Foil Dark Grey", "hex": "#595D60", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30083, "name": "Modulex Foil Light Grey", "hex": "#9C9C9C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30084, "name": "Modulex Foil Dark Green", "hex": "#006400", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 30085, "name": "Modulex Foil Light Green", "hex": "#7DB538", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30086, "name": "Modulex Foil Dark Blue", "hex": "#0057A6", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30087, "name": "Modulex Foil Light Blue", "hex": "#68AECE", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30088, "name": "Modulex Foil Violet", "hex": "#4B0082", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30089, "name": "Modulex Foil Dark Red", "hex": "#8B0000", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30090, "name": "Modulex Foil Yellow", "hex": "#FED557", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 30091, "name": "Modulex Foil Orange", "hex": "#F7AD63", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 31000, "name": "Modulex Dark Grey", "hex": "#6B5A5A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 31001, "name": "Modulex Blue", "hex": "#0057A6", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 31002, "name": "Modulex Very Light Grey", "hex": "#D9D5CC", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 65, "name": "Rubber Yellow", "hex": "#FAC80A", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 256, "name": "Rubber Black", "hex": "#1B2A34", "edge": "#808080", "alpha": 255, "type": "rubber" }, { "code": 273, "name": "Rubber Blue", "hex": "#1E5AA8", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 324, "name": "Rubber Red", "hex": "#B40000", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 350, "name": "Rubber Orange", "hex": "#D67923", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 375, "name": "Rubber Light Grey", "hex": "#8A928D", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 406, "name": "Rubber Dark Blue", "hex": "#19325A", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 449, "name": "Rubber Purple", "hex": "#671F81", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 490, "name": "Rubber Lime", "hex": "#A5CA18", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 496, "name": "Rubber Light Bluish Grey", "hex": "#969696", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 504, "name": "Rubber Flat Silver", "hex": "#898788", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 511, "name": "Rubber White", "hex": "#F4F4F4", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10002, "name": "Rubber Green", "hex": "#00852B", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10003, "name": "Rubber Dark Turquoise", "hex": "#069D9F", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10005, "name": "Rubber Dark Pink", "hex": "#D3359D", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10008, "name": "Rubber Dark Grey", "hex": "#545955", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10010, "name": "Rubber Bright Green", "hex": "#58AB41", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10019, "name": "Rubber Tan", "hex": "#D7BA8C", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10026, "name": "Rubber Magenta", "hex": "#901F76", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10028, "name": "Rubber Dark Tan", "hex": "#897D62", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10029, "name": "Rubber Bright Pink", "hex": "#FF9ECD", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10030, "name": "Rubber Medium Lavender", "hex": "#A06EB9", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10031, "name": "Rubber Lavender", "hex": "#CDA4DE", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10070, "name": "Rubber Reddish Brown", "hex": "#5F3109", "edge": "#808080", "alpha": 255, "type": "rubber" }, { "code": 10072, "name": "Rubber Dark Bluish Grey", "hex": "#646464", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10073, "name": "Rubber Medium Blue", "hex": "#7396C8", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10078, "name": "Rubber Light Nougat", "hex": "#FFC995", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10084, "name": "Rubber Medium Nougat", "hex": "#AA7D55", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10085, "name": "Rubber Medium Lilac", "hex": "#441A91", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10092, "name": "Rubber Nougat", "hex": "#BB805A", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10135, "name": "Rubber Pearl Light Grey", "hex": "#A0A0A0", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10137, "name": "Rubber Metallic Blue", "hex": "#5B7590", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10147, "name": "Rubber Pearl Dark Gold", "hex": "#83724F", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10148, "name": "Rubber Pearl Dark Grey", "hex": "#484D48", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10150, "name": "Rubber Pearl Very Light Grey", "hex": "#989B99", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10151, "name": "Rubber Very Light Bluish Grey", "hex": "#C8C8C8", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10189, "name": "Rubber Reddish Gold", "hex": "#AC8247", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10191, "name": "Rubber Bright Light Orange", "hex": "#FCAC00", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10200, "name": "Rubber Lemon Metallic", "hex": "#708224", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10212, "name": "Rubber Bright Light Blue", "hex": "#9DC3F7", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10226, "name": "Rubber Bright Light Yellow", "hex": "#FFEC6C", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10288, "name": "Rubber Dark Green", "hex": "#00451A", "edge": "#808080", "alpha": 255, "type": "rubber" }, { "code": 10297, "name": "Rubber Pearl Gold", "hex": "#AA7F2E", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10308, "name": "Rubber Dark Brown", "hex": "#352100", "edge": "#808080", "alpha": 255, "type": "rubber" }, { "code": 10320, "name": "Rubber Dark Red", "hex": "#720012", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10321, "name": "Rubber Dark Azure", "hex": "#469BC3", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10322, "name": "Rubber Medium Azure", "hex": "#68C3E2", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10323, "name": "Rubber Light Aqua", "hex": "#D3F2EA", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10326, "name": "Rubber Yellowish Green", "hex": "#E2F99A", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10330, "name": "Rubber Olive Green", "hex": "#77774E", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10378, "name": "Rubber Sand Green", "hex": "#708E7C", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 10484, "name": "Rubber Dark Orange", "hex": "#91501C", "edge": "#333333", "alpha": 255, "type": "rubber" }, { "code": 66, "name": "Rubber Trans Yellow", "hex": "#F5CD2F", "edge": "#B49208", "alpha": 128, "type": "rubber" }, { "code": 67, "name": "Rubber Trans Clear", "hex": "#FCFCFC", "edge": "#C9C9C9", "alpha": 128, "type": "rubber" }, { "code": 10035, "name": "Rubber Trans Bright Green", "hex": "#56E646", "edge": "#27AF18", "alpha": 128, "type": "rubber" }, { "code": 10036, "name": "Rubber Trans Red", "hex": "#C91A09", "edge": "#660D05", "alpha": 128, "type": "rubber" }, { "code": 10043, "name": "Rubber Trans Light Blue", "hex": "#AEE9EF", "edge": "#59D1DE", "alpha": 128, "type": "rubber" }, { "code": 10057, "name": "Rubber Trans Orange", "hex": "#F08F1C", "edge": "#9E5C0A", "alpha": 128, "type": "rubber" }, { "code": 10079, "name": "Rubber Milky White", "hex": "#EEEEEE", "edge": "#BABABA", "alpha": 240, "type": "rubber" }, { "code": 20000, "name": "Canvas Black", "hex": "#1B2A34", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 20001, "name": "Canvas Blue", "hex": "#1E5AA8", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20002, "name": "Canvas Green", "hex": "#00852B", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20004, "name": "Canvas Red", "hex": "#B40000", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20006, "name": "Canvas Brown", "hex": "#543324", "edge": "#1E1E1E", "alpha": 255, "type": "solid" }, { "code": 20007, "name": "Canvas Light Grey", "hex": "#8A928D", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20010, "name": "Canvas Bright Green", "hex": "#58AB41", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20014, "name": "Canvas Yellow", "hex": "#FAC80A", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20015, "name": "Canvas White", "hex": "#F4F4F4", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20019, "name": "Canvas Tan", "hex": "#D7BA8C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20022, "name": "Canvas Purple", "hex": "#671F81", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20028, "name": "Canvas Dark Tan", "hex": "#897D62", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20070, "name": "Canvas Reddish Brown", "hex": "#5F3109", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 20071, "name": "Canvas Light Bluish Grey", "hex": "#969696", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20072, "name": "Canvas Dark Bluish Grey", "hex": "#646464", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20086, "name": "Canvas Light Brown", "hex": "#7B5D41", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20288, "name": "Canvas Dark Green", "hex": "#00451A", "edge": "#808080", "alpha": 255, "type": "solid" }, { "code": 20320, "name": "Canvas Dark Red", "hex": "#720012", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20335, "name": "Canvas Sand Red", "hex": "#88605E", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 20500, "name": "Canvas Cream", "hex": "#F8F3E4", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 507, "name": "Obsolete Light Orange Brown", "hex": "#FA9C1C", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 16, "name": "Main Colour", "hex": "#FFFF80", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 24, "name": "Edge Colour", "hex": "#7F7F7F", "edge": "#333333", "alpha": 255, "type": "solid" }, { "code": 493, "name": "Magnet", "hex": "#656761", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 494, "name": "Electric Contact Alloy", "hex": "#D0D0D0", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 495, "name": "Electric Contact Copper", "hex": "#AE7A59", "edge": "#333333", "alpha": 255, "type": "metallic" }, { "code": 10047, "name": "Trans Sticker", "hex": "#FFFFFF", "edge": "#FFFFFF", "alpha": 16, "type": "transparent" }]

            function createMaterialv2(partColor) {
                const colorMap = new Map(ldrawColors.map(c => [String(c.code), c]));
                const colorMatch = colorMap.get(partColor);

                const materialType = colorMatch?.type || 'solid';
                const materialColor = colorMatch?.hex || '#ffffff';

                const params = {
                    color: new THREE.Color(materialColor),
                    opacity: colorMatch?.alpha / 255,
                    transparent: true,
                    reflectivity: 0.5,
                    roughness: 0.15,
                    metalness: 0.0,
                    clearcoat: 0.4,
                    envMapIntensity: 0.5,
                    clearcoatRoughness: 0.1
                };

                switch (materialType) {
                    case 'transparent':
                        params.roughness = 0.02;
                        params.transmission = 0.75;
                        params.ior = 1.55;
                        break;

                    case 'chrome':
                        params.roughness = 0.0;
                        params.metalness = 1.0;
                        params.clearcoat = 0.0;
                        break;

                    case 'metallic':
                        params.roughness = 0.25;
                        params.metalness = 0.75;
                        params.clearcoatRoughness = 0.05;
                        break;

                    case 'matteMetallic':
                        params.roughness = 0.45;
                        params.metalness = 0.8;
                        params.clearcoat = 0;
                        break;

                    case 'pearlescent':
                        params.roughness = 0.3;
                        params.clearcoat = 0.8;
                        params.clearcoatRoughness = 0.1;
                        break;

                    case 'rubber':
                        params.roughness = 0.9;
                        params.metalness = 0;
                        params.clearcoat = 0;
                        break;

                    case 'glitter':
                        params.clearcoat = 1;
                        params.roughness = 0.15;
                        break;

                    case 'speckle':
                        params.roughness = 0.5;
                        params.clearcoat = 0.2;
                        break;

                    case 'special':
                    case 'solid':
                    default:
                        break;
                }

                let material = new THREE.MeshPhysicalMaterial(params);
                material.userData.colorcode = partColor;
                material.name = partColor;
                return material;
            }

            let total = 0
            if (model_data.blocks) {
                total = model_data?.blocks?.length;
            }

            window.file_ver = model_data?.metadata?.file_version || '0.0';
            var complete = false;

            function loadParts(blocks, materials, index = 0) {
                if (index === blocks.length) {
                    showViewer(JSON.parse(window.creation_data));
                    return;
                }

                const block = blocks[index];

                if (!block.ldraw) {
                    if (debug === true) {
                        console.warn("skipping invalid part " + block);
                    }
                    loadParts(blocks, materials, index + 1);
                    return;
                }

                loader.load(`${block.ldraw}`, function (group) {
                    group.traverse((child) => {
                        //Default LDrawLoader lines
                        //I removed my own custom ones because they didn't look good
                        if (window.playerconfig.model.lines.ldraw === true && child.isLineSegments && child.userData.ldr_line != true) {
                            child.visible = false;
                            return;
                        }

                        let colorHex;

                        if (Array.isArray(materials)) {
                            colorHex = block.materials.map((matIdx, layerIdx) => {
                                const mat = materials[matIdx];
                                if (!mat) {
                                    throw new Error(`Object ${block.ldraw} references missing material index: ${matIdx}`);
                                }

                                return {
                                    id: layerIdx || block.id,
                                    name: mat.name,
                                    obj: block.id,
                                    colorcode: mat.colorcode ?? 0,
                                    textureID: mat.textureID ?? null,
                                    textureObj: mat.textureObj ?? null,
                                    opacity: mat.opacity
                                };
                            });
                        } else if (Array.isArray(block.materials) && block.materials.length > 0 && typeof block.materials[0] === 'object') {
                            colorHex = block.materials;
                        } else if (block.color) {
                            colorHex = "#" + block.color;
                        }

                        if (!child.isLineSegments) {
                            if (!Array.isArray(colorHex)) {
                                child.material = new THREE.MeshPhysicalMaterial({
                                    color: new THREE.Color(colorHex || "#ffffff")
                                });
                            } else if (Array.isArray(colorHex)) {
                                if (colorHex.length < 2) {
                                    let color = colorHex[0]?.colorcode || "0";
                                    let custommaterial = createMaterialv2(color);
                                    if (custommaterial) {
                                        child.material = custommaterial;
                                    } else {
                                        child.material = new THREE.MeshPhysicalMaterial({
                                            color: new THREE.Color("#ffffff")
                                        });
                                    }
                                }
                            }
                        }

                        if (child.isMesh && Array.isArray(child.material)) {
                            child.material.forEach((mat) => {
                                let originalMap = mat.map;
                                if (mat.name.includes("Main_Colour")) {
                                    var index = child.material.map(function (mmap) { return mmap.uuid; }).indexOf(mat.uuid);

                                    child.material[index] = mat.clone();
                                    child.material[index].needsUpdate = true;

                                    mat.name = child.material[index].name + '_' + child.uuid;

                                    child.userData.main_mat_uuid = mat.uuid;
                                    child.userData.main_mat_name = mat.name;
                                    child.userData.main_mat_index = index;

                                    if (colorHex) {
                                        if (Array.isArray(colorHex)) {
                                            let match = colorHex.find(m => m.id === index);
                                            let colorMap = new Map(ldrawColors.map(c => [String(c.code), c.hex]));

                                            if (match?.colorcode) {
                                                let colorMatch = colorMap.get(match.colorcode);
                                                child.material[index].color = new THREE.Color(colorMatch);
                                                child.material[index].userData.colorcode = colorHex?.colorcode;
                                            } else {
                                                child.material[index].color = new THREE.Color("#ffffff");
                                            }
                                        } else {
                                            child.material[index].color = new THREE.Color(colorHex || "#ffffff");
                                        }
                                    }
                                } else {
                                    var index = child.material.map(function (mmap) { return mmap.uuid; }).indexOf(mat.uuid);
                                    child.material[index] = mat.clone();
                                    child.material[index].needsUpdate = true;
                                    child.material[index].name = child.material[index].name + '_' + child.uuid;
                                    child.material[index].userData.colorcode = mat.userData.code;
                                }
                            });
                        }
                    });

                    if (block?.matrixw) {
                        if (block.matrixw?.elements) {
                            let matrix = new THREE.Matrix4().fromArray(block.matrixw.elements);
                            group.matrixAutoUpdate = true;
                            matrix.decompose(group.position, group.quaternion, group.scale);
                            group.updateMatrix();
                            group.updateMatrixWorld(true);
                        } else {
                            let matrix = new THREE.Matrix4().fromArray(block.matrixw);
                            group.matrixAutoUpdate = true;
                            matrix.decompose(group.position, group.quaternion, group.scale);
                            group.updateMatrix();
                            group.updateMatrixWorld(true);
                        }
                    } else {
                        group.position.set(block.position.x, block.position.y, block.position.z);
                        group.rotation.set(block.rotation.x, block.rotation.y, block.rotation.z);
                    }

                    scene.add(group);

                    loadParts(blocks, materials, index + 1);
                }, undefined, function (error) {
                    console.warn(`Failed to load block ${block.ldraw} ` + error);
                    console.log(block.ldraw);

                    if (debug === true) {
                        for (const key in error) {
                            console.error(`Error property '${key}':` + error[key]);
                        }
                        if (error.stack) {
                            console.error("Error stack:", error.stack);
                        }
                        if (error instanceof DOMException) {
                            console.error("DOMException name:" + error.name);
                            console.error("DOMException code:" + error.code);
                        }
                    }

                    loadParts(blocks, materials, index + 1);
                });
            }

            if (!window.playerconfig.model.allow_legacy_model === true) {
                loadParts(model_data.blocks, model_data.materials);
            } else {
                if (model_data[0]?.intersect?.object?.metadata?.generator && model_data[0]?.intersect?.object?.metadata?.generator == "Object3D.toJSON") {
                    let message = 'Legacy Gr8brik models are not compatible with this version of the viewer';
                    loading.innerText = `An error occurred: ${message}`;
                    document.getElementById("retry").style.display = "block";
                    throw new Error(message);
                } else {
                    loadParts(model_data.blocks, model_data.materials);
                }
            }

            function showViewer(_json) {
                document.title = `${_json.name} | gr8brik.rf.gd`;

                image.style.display = 'none';
                loading.style.display = "none";
                viewer.style.display = "block";

                wmark.style.display = "block";
                wmark.innerHTML = "<img src='/img/logo/simplev2.png' alt='Logo' title='Logo' /> gr8brik.rf.gd";

                stat_name.style.display = "block";
                stat_name.innerHTML += `<a href="/build/${_json.modelid}" target="_blank">${_json.name}</a>`;

                stat_username.style.display = "block";
                stat_username.innerHTML += `<a href="/@${encodeURIComponent(_json.user.name)}" target="_blank"><img src='${_json.user.image}' alt='User icon' title='User icon' />${_json.user.name}</a>`;

                stat_date.style.display = "block";
                stat_date.innerHTML += `${_json.date}`;

                button_settings.style.display = "block";

                animate();
            }

            window.showViewer = showViewer;

            document.getElementById('web-settings').addEventListener('click', function () {
                let settings = document.getElementById('web-settings-dropdown');
                if (settings.style.display == 'none') {
                    settings.style.display = 'block';
                } else {
                    settings.style.display = 'none';
                }
            });

            // show ldrawloader lines
            document.getElementById('show-lines').addEventListener('click', () => {
                const show = window.playerconfig.model.lines.ldraw === false;

                scene.traverse((o) => {
                    if (o.isLineSegments) {
                        o.visible = show;
                    }
                });

                window.playerconfig.model.lines.ldraw = show ? true : false; //why not bool bruh
            });

            window.addEventListener('resize', onWinResize, true);

            function onWinResize() {
                camera.aspect = window.innerWidth / window.innerHeight;
                camera.updateProjectionMatrix();
                renderer.setSize(window.innerWidth, window.innerHeight);
            }

            function animate() {
                requestAnimationFrame(animate);

                if (controls) {
                    controls.update();
                }

                renderer.render(scene, camera);
            }
            animate();
        }

        if (window.playerconfig.design.trans === false) {
            let elements = document.querySelectorAll('.box');

            elements.forEach(e => {
                e.classList.add("box-load");
                e.classList.remove("box");
            });
        }
    });
})();