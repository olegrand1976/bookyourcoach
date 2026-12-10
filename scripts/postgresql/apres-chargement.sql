-- Après pgloader (scripts/postgresql/generer-schema.sh, puis transfert des données au lot 5) : les ENUM MySQL deviennent
-- varchar(255) + contrainte CHECK « <table>_<colonne>_check », comme Laravel les crée sur pgsql ; les types ENUM
-- PostgreSQL créés par pgloader sont ensuite supprimés (on ne pourrait pas leur ajouter une valeur par une migration
-- Laravel ordinaire).
DO $$
DECLARE
  r record;
  valeurs text;
  defaut text;
BEGIN
  FOR r IN
    SELECT c.table_name, c.column_name, c.udt_name, c.column_default
    FROM information_schema.columns c
    JOIN pg_type t ON t.typname = c.udt_name AND t.typtype = 'e'
    WHERE c.table_schema = 'public'
    ORDER BY c.table_name, c.ordinal_position
  LOOP
    SELECT string_agg(quote_literal(e.enumlabel), ', ' ORDER BY e.enumsortorder) INTO valeurs
    FROM pg_enum e JOIN pg_type t ON t.oid = e.enumtypid WHERE t.typname = r.udt_name;
    defaut := regexp_replace(r.column_default, '::[a-z0-9_".]+$', '');
    IF r.column_default IS NOT NULL THEN
      EXECUTE format('ALTER TABLE %I ALTER COLUMN %I DROP DEFAULT', r.table_name, r.column_name);
    END IF;
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I TYPE varchar(255) USING %I::text',
                   r.table_name, r.column_name, r.column_name);
    IF defaut IS NOT NULL THEN
      EXECUTE format('ALTER TABLE %I ALTER COLUMN %I SET DEFAULT %s', r.table_name, r.column_name, defaut);
    END IF;
    EXECUTE format('ALTER TABLE %I ADD CONSTRAINT %I CHECK (%I::text IN (%s))',
                   r.table_name, r.table_name || '_' || r.column_name || '_check', r.column_name, valeurs);
  END LOOP;
  FOR r IN SELECT t.typname FROM pg_type t JOIN pg_namespace n ON n.oid = t.typnamespace
           WHERE t.typtype = 'e' AND n.nspname = 'public' LOOP
    EXECUTE format('DROP TYPE %I', r.typname);
  END LOOP;
END $$;
