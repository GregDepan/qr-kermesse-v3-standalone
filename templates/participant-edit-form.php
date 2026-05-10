<?php
// Formulaire d'édition d'un participant pour le modal AJAX
$fields = [
    'name' => 'Nom',
    'first_name' => 'Prénom',
    'email' => 'Email',
    'phone' => 'Téléphone',
    'guest_quota' => 'Quota invités'
];
$status_options = [
    'registered' => 'Inscrit',
    'checked_in' => 'Présent',
    'cancelled' => 'Annulé'
];
?>
<form id="edit-participant-form">
    <input type="hidden" name="participant_id" value="<?php echo esc_attr($participant->id); ?>">
    <?php foreach ($fields as $key => $label): ?>
        <div class="qr-form-group">
            <label for="edit_<?php echo $key; ?>"><?php echo $label; ?></label>
            <input type="<?php echo $key === 'email' ? 'email' : 'text'; ?>" 
                   id="edit_<?php echo $key; ?>" 
                   name="<?php echo $key; ?>" 
                   value="<?php echo esc_attr($participant->$key); ?>" 
                   class="qr-input" style="width:100%;">
        </div>
    <?php endforeach; ?>
    <div class="qr-form-group">
        <label for="edit_status">Statut</label>
        <select id="edit_status" name="status" class="qr-input" style="width:100%;">
            <?php foreach ($status_options as $val => $label): ?>
                <option value="<?php echo $val; ?>" <?php if ($participant->status === $val) echo 'selected'; ?>><?php echo $label; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</form>
