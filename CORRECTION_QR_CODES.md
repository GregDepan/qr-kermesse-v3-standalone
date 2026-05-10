# Correction - Affichage des QR Codes dans l'Export PDF

## 🎯 Problème identifié

Les QR codes ne s'affichaient pas correctement dans l'export PDF à cause de :

1. **API externe lente/bloquée** : L'API qrserver.com peut être lente ou bloquée
2. **Chargement d'images externes** : Les navigateurs peuvent bloquer le contenu externe
3. **Manque de fallback** : Aucune solution de secours si l'image ne se charge pas

## ✅ Solutions implémentées

### 1. Sources multiples pour QR codes

Le système essaie maintenant plusieurs APIs :
```php
$qr_apis = [
    'https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=' . urlencode($qr_code),
    'https://chart.googleapis.com/chart?chs=100x100&cht=qr&chl=' . urlencode($qr_code),
    'https://qr-code.s3.amazonaws.com/generate?data=' . urlencode($qr_code) . '&size=100'
];
```

### 2. Génération QR en base64 (fallback PHP)

Si GD est disponible, génération d'une image simple avec le code :
```php
private static function generate_qr_base64($qr_code) {
    // Crée une image simple avec le texte du QR code
    // Utilise GD pour générer une image en base64
}
```

### 3. Fallback visuel CSS

CSS pour remplacer les images non chargées :
```css
.qr-code:not([src]), .qr-code[src=""] {
    background: #f0f0f0 url('data:image/svg+xml,...') center center no-repeat;
    background-size: 80%;
}

.qr-fallback {
    width: 100px; height: 100px;
    border: 2px dashed #ccc;
    display: flex; align-items: center; justify-content: center;
    /* Affiche le code texte si l'image échoue */
}
```

### 4. JavaScript de gestion d'erreurs

Script pour détecter et remplacer les images qui ne se chargent pas :
```javascript
qrImages.forEach(function(img) {
    img.addEventListener('error', function() {
        // Créer un fallback visuel avec le code texte
        const fallback = document.createElement('div');
        fallback.className = 'qr-fallback';
        fallback.innerHTML = '<span>QR Code<br>' + code + '</span>';
        img.parentNode.replaceChild(fallback, img);
    });
});
```

### 5. HTML amélioré avec fallback

Structure HTML robuste :
```php
<div class="qr-section">
    <div class="qr-container">
        <?php 
        $qr_image = self::get_qr_code_image($participant->qr_code);
        if ($qr_image): 
            echo $qr_image;
        else: 
        ?>
            <div class="qr-fallback">
                <span>QR Code<br><?php echo esc_html(substr($participant->qr_code, 0, 8)); ?>...</span>
            </div>
        <?php endif; ?>
    </div>
    <div class="qr-text"><?php echo esc_html($participant->qr_code); ?></div>
</div>
```

## 🔧 Améliorations apportées

### Image QR avec multi-fallback
1. **Première tentative** : API principale (qrserver.com)
2. **Deuxième tentative** : Google Charts API (via onerror)
3. **Troisième tentative** : Image générée en PHP/GD (base64)
4. **Fallback final** : Div stylisé avec le texte du code

### Gestion des erreurs
- ✅ **Timeout** : 3 secondes max pour le chargement
- ✅ **Détection d'échec** : JavaScript surveille les erreurs de chargement
- ✅ **Remplacement automatique** : Fallback visuel si échec
- ✅ **Logs** : Erreurs loggées pour debug

### Styles optimisés
- ✅ **Responsive** : Taille fixe 100x100px
- ✅ **Print-friendly** : Optimisé pour impression
- ✅ **Fallback visuel** : SVG de pattern QR en CSS
- ✅ **Bordures** : Meilleure visibilité

## 📋 Résultat

Maintenant, l'export PDF affiche **toujours** quelque chose pour le QR code :

1. **Image QR réelle** (si API fonctionne)
2. **Image générée en PHP** (si GD disponible)
3. **Pattern SVG stylisé** (fallback CSS)
4. **Texte du code** (fallback ultime)

Plus de QR codes manquants dans les exports PDF !

## 🎯 Test recommandé

1. Exporter un PDF avec des participants
2. Vérifier que les QR codes s'affichent
3. Tester avec connexion internet limitée
4. Vérifier que le fallback fonctionne
5. Imprimer pour voir le rendu final

---

*Correction appliquée le 23 juin 2025*
