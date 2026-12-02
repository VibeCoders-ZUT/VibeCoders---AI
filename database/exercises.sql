-- Initial shared exercise catalog. Can be run again on an existing database.
-- Dodaje wspólne ćwiczenia startowe i pomija te, które już są w katalogu.
WITH catalog(name, muscle_group) AS (
    VALUES
        ('Wyciskanie sztangi na ławce płaskiej', 'Klatka piersiowa'),
        ('Wyciskanie hantli na ławce płaskiej', 'Klatka piersiowa'),
        ('Wyciskanie hantli na ławce skośnej', 'Klatka piersiowa'),
        ('Rozpiętki z hantlami', 'Klatka piersiowa'),
        ('Pompki', 'Klatka piersiowa'),
        ('Podciąganie na drążku', 'Plecy'),
        ('Wiosłowanie sztangą', 'Plecy'),
        ('Wiosłowanie hantlem', 'Plecy'),
        ('Ściąganie drążka wyciągu górnego', 'Plecy'),
        ('Martwy ciąg', 'Plecy'),
        ('Przysiady ze sztangą', 'Nogi'),
        ('Wypychanie nóg na suwnicy', 'Nogi'),
        ('Prostowanie nóg na maszynie', 'Nogi'),
        ('Uginanie nóg na maszynie', 'Nogi'),
        ('Wspięcia na palce', 'Nogi'),
        ('Wykroki z hantlami', 'Nogi'),
        ('Hip thrust', 'Nogi'),
        ('Wyciskanie sztangi nad głowę', 'Barki'),
        ('Wyciskanie hantli nad głowę', 'Barki'),
        ('Unoszenie hantli bokiem', 'Barki'),
        ('Odwrotne rozpiętki', 'Barki'),
        ('Face pull', 'Barki'),
        ('Uginanie ramion ze sztangą', 'Biceps'),
        ('Uginanie ramion z hantlami', 'Biceps'),
        ('Uginanie młotkowe', 'Biceps'),
        ('Prostowanie ramion na wyciągu', 'Triceps'),
        ('Wyciskanie francuskie', 'Triceps'),
        ('Pompki na poręczach', 'Triceps'),
        ('Deska', 'Brzuch'),
        ('Spięcia brzucha', 'Brzuch')
)
INSERT INTO exercise (name, muscle_group, user_id)
SELECT catalog.name, catalog.muscle_group, NULL
FROM catalog
WHERE NOT EXISTS (
    SELECT 1
    FROM exercise
    WHERE exercise.user_id IS NULL AND exercise.name = catalog.name
);
