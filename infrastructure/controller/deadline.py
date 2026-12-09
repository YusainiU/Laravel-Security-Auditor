"""Cooperative absolute deadlines for one controller exchange."""
from contextlib import contextmanager
from contextvars import ContextVar
import time

current = ContextVar("controller_deadline", default=None)


@contextmanager
def budget(deadline):
    outer = current.get()
    token = current.set(min(outer, deadline) if outer is not None else deadline)
    try:
        yield
    finally:
        current.reset(token)


def remaining(maximum=None):
    deadline = current.get()
    if deadline is None:
        return maximum
    available = deadline - time.monotonic()
    if available <= 0:
        raise TimeoutError("Controller deadline exceeded")
    return min(available, maximum) if maximum is not None else available
