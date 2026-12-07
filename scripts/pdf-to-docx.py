import sys
import os
from pdf2docx import Converter

def main():
    if len(sys.argv) < 3:
        sys.stderr.write("Usage: pdf-to-docx.py <input_pdf> <output_docx> [start_page] [end_page]\n")
        sys.exit(1)

    input_pdf = sys.argv[1]
    output_docx = sys.argv[2]
    start_page = int(sys.argv[3]) if len(sys.argv) > 3 and sys.argv[3].strip() != "" else 0
    end_page = int(sys.argv[4]) if len(sys.argv) > 4 and sys.argv[4].strip() != "" else None

    if not os.path.exists(input_pdf):
        sys.stderr.write(f"File tidak ditemukan: {input_pdf}\n")
        sys.exit(1)

    cv = Converter(input_pdf)
    try:
        cv.convert(output_docx, start=start_page, end=end_page)
    finally:
        cv.close()

if __name__ == "__main__":
    main()