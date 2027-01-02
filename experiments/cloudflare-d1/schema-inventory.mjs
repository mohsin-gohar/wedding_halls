// Read-only source inventory, not a SQL generator or runtime schema dump.
import { readdir, readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';

export async function inventory(root = fileURLToPath(new URL('../../database/migrations/', import.meta.url))) {
  const names = (await readdir(root)).filter(name => name.endsWith('.php')).sort();
  return Promise.all(names.map(async name => {
    const src = await readFile(resolve(root, name), 'utf8');
    const tables = Array.from(src.matchAll(/Schema::(create|table|dropIfExists|drop)\(\s*['"]([^'"]+)['"]/g),
      ([, operation, table]) => ({ operation, table }));
    const decimals = Array.from(src.matchAll(/->decimal\(\s*['"]([^'"]+)['"]\s*,\s*(\d+)\s*,\s*(\d+)/g),
      ([, column, precision, scale]) => ({ column, precision: Number(precision), scale: Number(scale) }));
    const flags = {
      enums: /->enum\(/.test(src),
      json: /->json\(/.test(src),
      foreignKeys: /->(?:foreignUuid|foreignId|foreign|constrained|dropForeign)\(/.test(src),
      alterations: /->(?:change|dropColumn|renameColumn|dropIndex|dropUnique)\(/.test(src),
      rawSql: /DB::(?:statement|select|raw|unprepared)\(|->(?:whereRaw|havingRaw|selectRaw)\(/.test(src),
      mysqlBranch: /(?:getDriverName\(\)|information_schema|SHOW CREATE TABLE|AUTO_INCREMENT)/i.test(src),
      dataTransform: /DB::table\(|::query\(|->update\(|->insert\(/.test(src),
    };
    return { name, tables, decimals, flags };
  }));
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const entries = await inventory();
  console.log(JSON.stringify({ migrationCount: entries.length, entries }, null, 2));
}
