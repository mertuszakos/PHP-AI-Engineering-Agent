### Batch Embedding Benchmark Results

**Total processed chunks:** 341

| Batch size | Requests | Duration (s) | Chunks/sec | Ms/chunk |
|---:|---:|---:|---:|---:|
| 1 | 341 | 64.39 | 5.30 | 188.83 |
| 8 | 43 | 10.95 | 31.14 | 32.11 |
| 16 | 22 | 7.05 | 48.39 | 20.67 |
| 32 | 11 | 4.81 | 70.93 | 14.10 |
| 64 | 6 | 3.83 | 89.06 | 11.23 |

Based on our benchmark, a batch size of 32 achieved a 13.39x speedup compared to single-chunk embedding calls.

- Embedding model: `text-embedding-3-small`
- Vector store: `InMemoryVectorStore`
- Default batch size: `32`
- Single benchmark run per batch size
- Request counts calculated from chunk count and batch size
