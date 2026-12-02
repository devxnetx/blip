@csrf
@if ($lead->exists)
    @method('PUT')
@endif
<label for="name">Име</label>
<input id="name" name="name" value="{{ old('name', $lead->name) }}" maxlength="120" required>
<label for="email">Имейл</label>
<input id="email" name="email" type="email" value="{{ old('email', $lead->email) }}" maxlength="255" required>
<label for="phone">Телефон</label>
<input id="phone" name="phone" value="{{ old('phone', $lead->phone) }}" maxlength="200" placeholder="По избор. Повече от един, разделени със запетая.">
<label for="website">Уебсайт</label>
<input id="website" name="website" value="{{ old('website', $lead->website) }}" maxlength="255" placeholder="https://">
<label for="socials">Социални мрежи</label>
<textarea id="socials" name="socials" rows="3" maxlength="2000" placeholder="Instagram, Facebook, друго">{{ old('socials', $lead->socials) }}</textarea>
<label for="info">Обща информация</label>
<textarea id="info" name="info" rows="5" maxlength="5000">{{ old('info', $lead->info) }}</textarea>
<label for="image">Снимка</label>
<input id="image" name="image" type="file" accept="image/*">
@if ($lead->imageUrl())
    <div class="photos" style="margin-top:10px;">
        <img src="{{ $lead->imageUrl() }}" alt="">
    </div>
    <label class="check"><input type="checkbox" name="remove_image" value="1"> Махни снимката</label>
@endif
<div class="form-actions">
    <button type="submit">Запази</button>
</div>
