"""Installed beside root-owned controller modules; invoke with python3 -I."""
import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parent))
from daemon import main
main()
