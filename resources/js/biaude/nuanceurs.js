/*
 * Les petits programmes de la carte graphique (GLSL) qui font porter la biaude :
 * la même déformation (bras baissés, tissu simulé) s'applique à toutes les
 * pièces, donc le zados, les galons, les patchs et les manches suivent toujours.
 * Rien n'est déplacé dans la biaude elle-même.
 *
 * Valeurs partagées (mannequin.js) : portee (0 : biaude seule, 1 : portée),
 * versMonde et versModele (place de la biaude), ecarts (l'image du tissu
 * simulé), basDuTissu, bras (gauche, coude, droit), balancement des bras,
 * jambes (cuisses, genoux), chevilles, torsion du buste, elan (montée du corps).
 */
import { GRILLE, LIBRE } from './tissu-porte';

const decimal = (n) => n.toFixed(4);

/** Où va un point `p` du modèle. CORPS : le mannequin lui-même, qui marche ; sinon un tissu. */
const DEFORMATION = `
uniform mat4 versMonde, versModele;
uniform sampler2D ecarts;
uniform float portee, basDuTissu, elan, torsion;
uniform vec4 bras, jambes;
uniform vec2 balancement, chevilles;

vec2 pivoter(vec2 v, float a) { float c = cos(a), s = sin(a); return vec2(c * v.x - s * v.y, s * v.x + c * v.y); }

vec3 porter(vec3 p) {
    float cote = p.x < 0. ? -1. : 1.;
    vec3 q = vec3(abs(p.x), p.yz);
    float epaule = smoothstep(1.49, 1.57, q.x + q.y);
    float surLeBras = epaule * smoothstep(.195, .36, q.x);

#ifdef CORPS
    if (q.y < 1.05 && epaule < .5) { // jambes : cheville, genou, hanche
        float droite = smoothstep(-.035, .035, p.x);
        float cuisse = mix(jambes.x, jambes.y, droite) * smoothstep(1.02, .82, q.y);
        float genou = mix(jambes.z, jambes.w, droite) * smoothstep(.58, .44, q.y);
        vec2 v;
        if (q.y < .16) {
            v = pivoter(vec2(p.z + .02, p.y - .085), mix(chevilles.x, chevilles.y, droite) * smoothstep(.15, .08, q.y));
            p.yz = vec2(v.y + .085, v.x - .02);
        }
        v = pivoter(vec2(p.z, p.y - .50), -genou);
        p.yz = vec2(v.y + .50, v.x);
        v = pivoter(vec2(p.z, p.y - .93), cuisse);
        p.yz = vec2(v.y + .93, v.x);
    }
#else
    if (p.y < ${decimal(LIBRE.haut)} && epaule < 1.) { // le bas de la biaude, lu dans le tissu simulé
        float u = atan(p.x / ${decimal(LIBRE.x)}, -p.z / ${decimal(LIBRE.z)}) / ${decimal(LIBRE.angle)};
        vec2 t = vec2(clamp(u, -1., 1.) * .5 + .5, clamp((${decimal(LIBRE.haut)} - p.y) / (${decimal(LIBRE.haut)} - basDuTissu), 0., 1.));
        t = (t * vec2(${GRILLE.largeur - 1}., ${GRILLE.hauteur - 1}.) + .5) / vec2(${GRILLE.largeur}., ${GRILLE.hauteur}.);
        p += texture2D(ecarts, t).xyz * (1. - epaule) * portee;
    }
#endif

    if (surLeBras > 0.) { // le bras se baisse autour de l'épaule, et le coude se plie
        vec3 jointure = vec3(.186, 1.478, -.004);
        vec2 long_ = vec2(.7071, -.7071), travers = vec2(.7071, .7071);
        vec3 r = vec3(q.x, p.y, p.z) - jointure;
        float s = dot(r.xy, long_), h = dot(r.xy, travers);
#ifndef CORPS
        { // plis de la manche, au coude et au-dessus du poignet
            vec2 o = vec2(h - .010 - .055 * s, r.z);
            float b = atan(o.y, o.x), onde = s * 88. + 2.6 * sin(b + .9) + 1.1 * sin(2. * b);
            float pli = .0030 * (pow(.5 + .5 * sin(onde), 2.) * 1.6 - .5) * (.55 + .45 * cos(b - 1.2)) * exp(-pow((s - .29) / .075, 2.))
                + .0022 * sin(s * 61. + 3. * sin(b - .6)) * (.5 + .5 * sin(b + 2.)) * exp(-pow((s - .47) / .07, 2.));
            o = normalize(o + 1e-5) * pli * surLeBras * portee;
            h += o.x;
            r.z += o.y;
        }
#endif
        float coude = smoothstep(.22, .38, s) * surLeBras * bras.y * portee;
        vec2 v = pivoter(vec2(s - .30, r.z), coude);
        s = v.x + .30;
        r = vec3(long_ * s + travers * h, v.y);
        r.xy = pivoter(r.xy, -(cote > 0. ? bras.x : bras.z) * surLeBras * portee);
        r.zy = pivoter(r.zy, (cote > 0. ? balancement.x : balancement.y) * surLeBras * portee);
        p = r + jointure;
        p.x *= cote;
    }

    float buste = max(surLeBras, smoothstep(1., 1.36, q.y)) * torsion * portee;
    if (buste != 0.) p.xz = pivoter(p.xz, buste);
    p.y += elan * portee;
    return p;
}
`;

/** Sans mannequin (portee = 0), les calculs d'origine de three.js sont gardés tels quels. */
const NORMALE = `#include <defaultnormal_vertex>
if (portee > 0.) {
    vec3 n = normalize(mat3(versModele) * (mat3(modelMatrix) * objectNormal)), ici = (versModele * (modelMatrix * vec4(position, 1.))).xyz;
    vec3 a = normalize(abs(n.y) < .9 ? cross(vec3(0., 1., 0.), n) : cross(vec3(1., 0., 0.), n)), b = cross(n, a);
    const float e = .016;
    vec3 da = porter(ici + a * e) - porter(ici - a * e), db = porter(ici + b * e) - porter(ici - b * e), nn = cross(da, db);
    if (dot(nn, nn) > 1e-10) n = normalize(nn);
    transformedNormal = normalize(mat3(viewMatrix) * (mat3(versMonde) * n));
    #ifdef FLIP_SIDED
    transformedNormal = -transformedNormal;
    #endif
}`;

const PLACE = (vue) => `
vec4 mvPosition = portee > 0.
    ? ${vue} * (versMonde * vec4(porter((versModele * (modelMatrix * vec4(transformed, 1.))).xyz), 1.))
    : modelViewMatrix * vec4(transformed, 1.);
gl_Position = projectionMatrix * mvPosition;`;

const DANS_LE_MONDE = `
#if defined(USE_ENVMAP) || defined(DISTANCE) || defined(USE_SHADOWMAP)
vec4 worldPosition = modelMatrix * vec4(transformed, 1.);
if (portee > 0.) worldPosition = versMonde * vec4(porter((versModele * worldPosition).xyz), 1.);
#endif`;

/** Branche la déformation sur le programme d'une matière. L'ombre se dessine depuis la lumière (`vueDeLaLumiere`). */
export function deformer(nuanceur, { corps, ombre }) {
    nuanceur.vertexShader =
        (corps ? '#define CORPS\n' : '') +
        (ombre ? 'uniform mat4 vueDeLaLumiere;\n' : '') +
        DEFORMATION +
        nuanceur.vertexShader
            .replace('#include <defaultnormal_vertex>', NORMALE)
            .replace('#include <project_vertex>', PLACE(ombre ? 'vueDeLaLumiere' : 'viewMatrix'))
            .replace('#include <worldpos_vertex>', DANS_LE_MONDE);
}

/**
 * Le grain des vêtements du mannequin, dessiné par la carte graphique. `etoffe`
 * (mannequin.json) : 0 peau, 1 chemise, 2 cravate, 3 pull, 4 pantalon, 5 et 7 casquette, 6 mocassins.
 */
const GRAIN = `#include <color_fragment>
{
    float etoffe = floor(vEtoffe + .5);
    vec3 P = vEndroit;
    float finesse = length(fwidth(P)); // le grain s'efface de loin
    float pres = 1. - smoothstep(.0004, .0014, finesse), moyen = 1. - smoothstep(.002, .006, finesse);
    vec3 c = diffuseColor.rgb;
    if (etoffe == 3.) { // pull : mailles jersey, bords côtelés
        float v = (abs(P.x) - (P.y - 1.345) * .335) * .9482;
        float cote = max(P.z > 0. ? 1. - smoothstep(.0145 - finesse, .0145 + finesse, v) : 0., 1. - smoothstep(1.070 - finesse, 1.070 + finesse, P.y));
        float k = abs(fract(P.x / .0046) - .5) * 2., m = abs(fract(P.y / .0040 + k * .55) - .5) * 2.;
        float maille = (.80 + .34 * smoothstep(.05, .75, m)) * (.86 + .18 * smoothstep(0., .35, k) * smoothstep(1., .65, k));
        float cotele = .70 + .42 * smoothstep(.15, .7, abs(fract((P.y < 1.08 ? P.x : v) / .0052) - .5) * 2.);
        c *= mix(1., mix(maille, cotele, cote), pres);
        c *= 1. - .24 * cote;
    } else if (etoffe == 4.) {
        float t = abs(fract((P.x + P.z) * 260. + P.y * 300.) - .5) * 2.;
        c *= 1. + (.55 * t - .28) * pres;
    } else if (etoffe == 2.) {
        float t = abs(fract((P.x * .9 + P.y) * 330.) - .5) * 2.;
        c *= 1. + (.8 * t - .35) * pres;
        c += .012 * smoothstep(.55, .75, abs(fract((P.x + P.y) * 42.) - .5) * 2.) * moyen;
    } else if (etoffe == 1.) {
        float t = abs(fract(P.x * 420.) - .5) + abs(fract(P.y * 420.) - .5);
        c *= 1. - .07 * t * pres;
    } else if (etoffe >= 5. && etoffe != 6.) { // casquette : sergé, coutures doublées, œillets, ouverture et sangle derrière
        float t = abs(fract((P.x - P.z) * 230. + P.y * 280.) - .5) * 2.;
        c *= 1. + (.36 * t - .18) * pres;
        if (etoffe == 5.) {
            float r = length(vec2(P.x, P.z + .006)), a = atan(P.x, P.z + .006), K = 1.0471976, q = abs(a - floor(a / K + .5) * K) * r;
            float piqure = (1. - smoothstep(.0006, .0014, abs(q - .0052))) * step(.35, fract(P.y * 230.));
            c *= 1. + .45 * piqure * moyen;
            c *= 1. - .35 * (1. - smoothstep(.0002, .0012, q)) * moyen;
            float am = abs(a - (floor(a / K) + .5) * K) * r, oeillet = length(vec2(am, (P.y - 1.886) * 1.15));
            c *= 1. + .35 * (1. - smoothstep(.0006, .0014, abs(oeillet - .0036)));
            c *= 1. - .8 * (1. - smoothstep(.0015, .0024, oeillet));
            if (P.z < -.05) {
                float x = P.x, y = P.y - 1.796, d = y < .012 ? abs(x) - .031 : length(vec2(x, y - .012)) - .031, g = max(finesse * .8, .0004);
                float trou = 1. - smoothstep(-g, g, d), sangle = smoothstep(.0045 - g, .0045 + g, y) * (1. - smoothstep(.0185 - g, .0185 + g, y));
                vec3 dedans = vec3(.50, .45, .39) * (.62 + .38 * smoothstep(.0, .03, -d));
                c = mix(c, mix(dedans, c * 1.08, sangle), trou);
                c *= 1. + .5 * (1. - smoothstep(.0005, .0012, abs(d - .0035))) * moyen * (1. - trou);
                float boucle = max(abs(x - .012) - .0062, abs(y - .0115) - .0085), creux = max(abs(x - .012) - .0040, abs(y - .0115) - .0058);
                c = mix(c, vec3(.62, .60, .55), (1. - smoothstep(-g, g, boucle)) * smoothstep(-g, g, creux));
            }
        }
    }
    diffuseColor.rgb = c;
    grainDeLEtoffe = etoffe;
}`;

export function mettreLeGrain(nuanceur) {
    nuanceur.vertexShader =
        'attribute float etoffe; varying float vEtoffe; varying vec3 vEndroit;\n' + nuanceur.vertexShader.replace('#include <begin_vertex>', '#include <begin_vertex>\nvEtoffe = etoffe; vEndroit = position;');
    nuanceur.fragmentShader =
        'varying float vEtoffe; varying vec3 vEndroit; float grainDeLEtoffe;\n' +
        nuanceur.fragmentShader
            .replace('#include <color_fragment>', GRAIN)
            .replace(
                '#include <roughnessmap_fragment>',
                '#include <roughnessmap_fragment>\nroughnessFactor = grainDeLEtoffe < .5 ? .52 : grainDeLEtoffe == 2. ? .42 : grainDeLEtoffe == 3. ? .95 : roughnessFactor;',
            );
}
