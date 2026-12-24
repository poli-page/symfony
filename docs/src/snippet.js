/**
 * The lines of an example app file between `// #region name` and
 * `// #endregion name`, without their shared indentation. The markers of
 * regions nested in it are dropped.
 */
export function region(source, name) {
  const lines = source.split('\n');
  const start = lines.findIndex((line) => line.trim() === `// #region ${name}`);
  const end = lines.findIndex((line) => line.trim() === `// #endregion ${name}`);
  if (start < 0 || end < start) {
    throw new Error(`No region "${name}" in the example app file`);
  }
  const body = lines
    .slice(start + 1, end)
    .filter((line) => !/^\s*\/\/ #(end)?region /.test(line));
  const indent = Math.min(
    ...body.filter((line) => line.trim()).map((line) => line.length - line.trimStart().length),
  );
  return body.map((line) => line.slice(indent)).join('\n');
}
